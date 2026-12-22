#!/usr/bin/env python3
"""The update manifest: read README.md, build the JSON files, check the result.

    .github/release-manifest.py metadata          the metadata block is complete (CI)
    .github/release-manifest.py build             write gh-pages-json/readme_meta.json
                                                  and gh-pages-json/plugin_<slug>.json
    .github/release-manifest.py check <manifest> <zip>
                                                  the manifest that will be deployed
                                                  describes exactly this ZIP

Every installed copy of the plugin reads plugin_<slug>.json. release.yml runs
"build" and "check" before it publishes anything: a release whose manifest
cannot be built must not exist, because no site would ever be offered it.

Metadata are the "**Name:** value" lines above the first "## " heading of
README.md. Lines of that form further down are ordinary text. All JSON is
written by json.dumps(), never put together as text.

"build" and "check" read the environment release.yml sets: GITHUB_REPOSITORY,
GITHUB_REF, PLUGIN_SLUG, TAG_NAME, DATE, DOWNLOAD_URL, SHA256_HASH.

Identical in every JPKCom plugin. Needs nothing but the standard library.
"""
import hashlib
import json
import os
import re
import sys
import zipfile
from pathlib import Path

NUMBER = re.compile(r'[0-9]+(\.[0-9]+)+')
# Required: without these the updater offers a wrong update or the details window is broken.
REQUIRED = ('PluginName', 'Version', 'Requiresatleast', 'Testedupto', 'RequiresPHP', 'Author', 'Contributors', 'Tags')
NUMBERS = ('Version', 'Requiresatleast', 'Testedupto', 'RequiresPHP')
# "faq" may be empty, not every plugin has one.
REQUIRED_SECTIONS = ('description', 'installation', 'changelog')


class Problem(Exception):
    pass


def need(condition, message):
    if not condition:
        raise Problem(message)


def env(name):
    value = os.environ.get(name, '')
    need(value != '', f'the environment variable {name} is empty')
    return value


def readme_metadata():
    """{"PluginName": "...", "Requiresatleast": "..."}: names without spaces, values as written."""
    meta = {}
    for line in Path('README.md').read_text(encoding='utf-8').splitlines():
        if line.startswith('## '):
            break
        match = re.match(r'\*\*([^:*]+):\*\*(.*)', line)
        if not match:
            continue
        name = re.sub(r'\s', '', match.group(1))
        need(name not in meta, f'README.md: "{match.group(1)}" occurs twice above the first "## " heading')
        meta[name] = match.group(2).strip()
    missing = [name for name in REQUIRED if not plain(meta.get(name, ''))]
    need(not missing, f'README.md: no value above the first "## " heading for {", ".join(missing)}')
    for name in NUMBERS:
        need(NUMBER.fullmatch(plain(meta[name])), f'README.md: {name} is not a version number: {meta[name]!r}')
    return meta


def plain(value):
    """A metadata value without Markdown emphasis."""
    return value.replace('*', '').strip()


def names(value):
    return [part.strip() for part in value.split(',') if part.strip()]


def write_json(path, data):
    path.write_text(json.dumps(data, indent=2, ensure_ascii=False, allow_nan=False), encoding='utf-8')


def build():
    meta = readme_metadata()
    slug, repository = env('PLUGIN_SLUG'), env('GITHUB_REPOSITORY')
    out = Path('gh-pages-json')
    write_json(out / 'readme_meta.json', {**meta, '_generated': True})

    def value(name, default=''):
        return plain(meta.get(name, default))

    def section(name):
        path = out / f'{name}.html'
        return path.read_text(encoding='utf-8') if path.exists() else ''

    # Only files that exist: a missing one would be a broken image in wp-admin.
    pages = f'https://{repository.split("/")[0].lower()}.github.io/{slug}'

    def images(files):
        return {key: f'{pages}/{file}' for key, file in files.items() if Path(file).is_file()}

    write_json(out / f'plugin_{slug}.json', {
        'name': value('PluginName'),
        'display_name': value('PluginName'),
        'slug': slug,
        'version': value('Version'),
        'download_url': env('DOWNLOAD_URL'),
        'checksum_sha256': env('SHA256_HASH'),
        'requires': value('Requiresatleast'),
        'tested': value('Testedupto'),
        'requires_php': value('RequiresPHP'),
        'author': value('Author'),
        'author_profile': value('AuthorURI'),
        'contributors': {
            user: {
                'profile': f'https://profiles.wordpress.org/{user}',
                'avatar': f'https://wordpress.org/grav-redirect.php?user={user}&s=36',
            } for user in names(meta['Contributors'])
        },
        'tags': names(meta['Tags']),
        'license': value('License', 'GPL-2.0-or-later'),
        'license_uri': value('LicenseURI', 'https://www.gnu.org/licenses/gpl-2.0.html'),
        'text_domain': value('TextDomain'),
        'domain_path': value('DomainPath', '/languages'),
        'network': value('Network').lower() == 'true',
        'requires_plugins': names(value('RequiresPlugins')),
        'homepage': value('PluginURI', f'https://github.com/{repository}'),
        'last_updated': env('DATE'),
        'sections': {name: section(name) for name in (*REQUIRED_SECTIONS, 'faq')},
        'readme_html': Path('gh-pages-html/readme.html').read_text(encoding='utf-8'),
        'banners': images({'low': 'assets/banner-772x250.avif', 'high': 'assets/banner-1544x500.avif'}),
        'icons': images({'1x': 'assets/icon-128x128.png', '2x': 'assets/icon-256x256.png', 'default': 'assets/icon-256x256.png'}),
    })


def header(text, name):
    match = re.search(r'^[ \t/*#@]*' + re.escape(name) + r':(.*)$', text, re.M)
    return match.group(1).strip() if match else ''


def check(manifest, archive):
    """Compares the finished file with the tag and the ZIP, not with what "build" was given."""
    slug = env('GITHUB_REPOSITORY').split('/')[-1]
    tag = env('GITHUB_REF').split('/')[-1]
    version = tag.removeprefix('v')

    need(Path(manifest).name == f'plugin_{slug}.json', f'the manifest is called {Path(manifest).name}, the updater asks for plugin_{slug}.json')
    try:
        data = json.loads(Path(manifest).read_bytes().decode('utf-8'))
    except ValueError as error:
        raise Problem(f'the manifest is not valid JSON: {error}') from None
    need(isinstance(data, dict), 'the manifest is not a JSON object')

    # The updater uses these as text and shows an empty value for anything else.
    for key in ('name', 'slug', 'version', 'download_url', 'checksum_sha256', 'requires', 'tested', 'requires_php', 'author', 'last_updated', 'readme_html'):
        need(isinstance(data.get(key), str) and data[key].strip(), f'the manifest has no "{key}"')
    for key, expected in {
        'slug': slug,
        'version': version,
        'download_url': f'https://github.com/{env("GITHUB_REPOSITORY")}/releases/download/{tag}/{slug}.zip',
        'checksum_sha256': hashlib.sha256(Path(archive).read_bytes()).hexdigest(),
    }.items():
        need(data[key] == expected, f'the manifest says {key} = {data[key]!r}, expected {expected!r}')
    for key in ('requires', 'tested', 'requires_php'):
        need(NUMBER.fullmatch(data[key]), f'the manifest says {key} = {data[key]!r}, which is not a version number')

    sections = data.get('sections')
    need(isinstance(sections, dict), 'the manifest has no "sections"')
    for key in REQUIRED_SECTIONS:
        html = sections.get(key)
        need(isinstance(html, str) and re.sub(r'<[^>]*>', '', html).strip(), f'the section "{key}" of the manifest is empty')
    need(version in sections['changelog'], f'the changelog in the manifest does not mention {version}')

    # The ZIP is what gets installed. WordPress decides by the manifest whether a
    # site is new enough: a wrong value there offers the update to nobody, or to
    # sites it does not run on.
    try:
        with zipfile.ZipFile(archive) as package:
            broken = package.testzip()
            main = package.read(f'{slug}/{slug}.php').decode('utf-8')
    except (zipfile.BadZipFile, KeyError) as error:
        raise Problem(f'the ZIP cannot be installed: {error}') from None
    need(broken is None, f'the ZIP is damaged: {broken}')
    for key, name in {'version': 'Version', 'name': 'Plugin Name', 'requires': 'Requires at least', 'requires_php': 'Requires PHP', 'tested': 'Tested up to'}.items():
        need(header(main, name) == data[key], f'the plugin in the ZIP says {name}: {header(main, name)!r}, the manifest {data[key]!r}')
    print(f'OK - {Path(manifest).name}: version {version}, SHA-256 {data["checksum_sha256"]}')


def main(arguments):
    try:
        if arguments == ['metadata']:
            print(f'OK - README.md: {len(readme_metadata())} metadata lines.')
        elif arguments == ['build']:
            build()
        elif len(arguments) == 3 and arguments[0] == 'check':
            check(arguments[1], arguments[2])
        else:
            print(__doc__)
            return 2
    except (Problem, OSError, UnicodeDecodeError) as error:
        print(f'::error::{error}')
        return 1
    return 0


if __name__ == '__main__':
    os.chdir(Path(__file__).resolve().parent.parent)
    sys.exit(main(sys.argv[1:]))
