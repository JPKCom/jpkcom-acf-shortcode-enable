--[[
Pandoc filter for the documentation page (index.html on gh-pages), used together
with docs-page.html. Identical in every JPKCom plugin.

- The page title is the first "# " heading of README.md.
- A list of the "## " headings follows before the first of them.
- Every table goes into a named region that can take the focus. Otherwise a wide
  table cannot be scrolled with the keyboard. The name is the heading above it,
  with a number if another table already has that name.
- The browser chooses the column widths. Pandoc would make them as wide as the
  dashes in the Markdown source, mostly all the same.
- "\|" in code in a table is "|", as on GitHub. Pandoc keeps the backslash.
]]
local text = pandoc.utils.stringify
local heading
local used = {}

local function region(tbl)
	local base = heading or "Table"
	local name, number = base, 1
	while used[name] do
		number = number + 1
		name = base .. " " .. number
	end
	used[name] = true

	tbl = tbl:walk({
		Code = function(code)
			code.text = code.text:gsub("\\|", "|")
			return code
		end,
	})
	tbl.colspecs = tbl.colspecs:map(function(spec) return { spec[1] } end)
	return pandoc.Div({ tbl }, { role = "region", tabindex = "0", ["aria-label"] = name })
end

function Pandoc(doc)
	local title, first
	local links, blocks = pandoc.List(), pandoc.List()

	for _, block in ipairs(doc.blocks) do
		if block.t == "Header" then
			heading = text(block)
			if block.level == 1 then
				title = title or heading
			elseif block.level == 2 and block.identifier ~= "" then
				first = first or #blocks + 1
				links:insert({ pandoc.Plain({ pandoc.Link(block.content, "#" .. block.identifier) }) })
			end
		elseif block.t == "Table" then
			block = region(block)
		else
			-- in a list or a quote
			block = block:walk({ Table = region })
		end
		blocks:insert(block)
	end

	if #links > 1 then
		blocks:insert(first, pandoc.RawBlock("html", '<nav aria-label="Contents">'))
		blocks:insert(first + 1, pandoc.BulletList(links))
		blocks:insert(first + 2, pandoc.RawBlock("html", "</nav>"))
	end
	doc.meta.pagetitle = title or "JPKCom Plugin Docs"
	doc.blocks = blocks
	return doc
end
