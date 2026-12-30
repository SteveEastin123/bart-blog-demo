"""Render the Installation and Integration Guide, Testing Guide and Developer Reference."""
from html import escape
from pathlib import Path
import re

from reportlab.pdfbase.pdfmetrics import registerFont, stringWidth
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.pdfgen.canvas import Canvas

from guide_inventory import FILE_PADDING, FILE_WIDTHS, inventory_pages, source_inventory
from guide_pdf import (
    ACCENT, BODY_BOTTOM, BOLD, CONTENT, FONT, HEADING_SPACE_AFTER, HEADING_SPACE_BEFORE,
    HEIGHT, INK, MARGIN, PAGE_TOP, PANEL, PLUGIN_NAME, WIDTH,
    list_flow, paragraph, pdf_contents, pdf_footer, section_heading, table_flow,
)

ROOT = Path(__file__).resolve().parents[1]
DEVELOPER_SOURCE = ROOT / "docs/wordpress_developer_handoff_package.md"
TESTING_SOURCE = ROOT / "docs/wordpress_testing_guide.md"
DESIGN_SOURCE = ROOT / "docs/wordpress_technical_design_guide.md"
DEVELOPER_PDF = "Ehrman-Search-Installation-and-Integration-Guide.pdf"
TESTING_PDF = "Ehrman-Search-Testing-Guide.pdf"
DESIGN_PDF = "Ehrman-Search-Developer-Reference.pdf"
GUIDE_PDFS = (DEVELOPER_PDF, TESTING_PDF, DESIGN_PDF)

font_path = Path("C:/Windows/Fonts/consola.ttf")
if font_path.exists():
    MONO, MONO_SIZE = "Guide-Mono", 10
    registerFont(TTFont(MONO, str(font_path)))
else:
    # Courier has wider characters than Consolas at the same point size.
    MONO, MONO_SIZE = "Courier", 9


def markup(text, files=()):
    def inline_code(match):
        name = match[1]
        code = f'<font name="{MONO}" size="{MONO_SIZE}">{name}</font>'
        if name in files:
            return f'<a href="#source-{name}" color="#{ACCENT.hexval()[2:]}">{code}</a>'
        if files and name.startswith(("src/", "templates/", "assets/")) and not name.endswith("/"):
            raise ValueError(f"Unknown source file: {name}")
        return code

    html = re.sub(r"`([^`]+)`", inline_code, escape(text))
    # Keep Markdown section links local to the PDF. ReportLab rejects missing destinations.
    html = re.sub(r"\[([^\]]+)\]\(#([a-z0-9-]+)\)",
                  rf'<a href="#\2" color="#{ACCENT.hexval()[2:]}">\1</a>', html)
    return re.sub(r"\*\*(.+?)\*\*", r"<b>\1</b>", html)


def table(rows, files):
    data = [[v.strip() for v in r.strip("|").split("|")] for r in rows]
    if len(data) < 3 or not all(re.fullmatch("-+", cell) for cell in data[1]):
        raise ValueError("Expected a Markdown table with a header separator")
    columns = {
        "Test to perform": [0.50, 0.50],
        "Purpose": [0.20, 0.49, 0.31],
        "Page": [0.24, 0.44, 0.32],
        "Guide file": [0.58, 0.42],
        "Reported problem": [0.25, 0.75],
        "Field": [0.29, 0.71],
        "Code or message": [0.43, 0.57],
        "Evidence": [0.27, 0.73],
        "Changed area": [0.32, 0.68],
        "Source file": FILE_WIDTHS,
        "Hook or route": [0.46, 0.54],
    }
    header = data[0][0]
    inventory = header == "Source file"
    screen_map = data[0][1] == "Entry point and related files"
    body = []
    for row in data[2:]:
        cells = [markup(v, files).replace(" &lt;br&gt; ", "<br/>") for v in row]
        if inventory:
            cells[0] = f'<a name="source-{escape(row[0])}"/>' + cells[0]
        body.append(cells)
    return table_flow({
        "widths": [0.25, 0.75] if screen_map else columns.get(header, [0.40, 0.60]),
        "headers": [markup(v) for v in data[0]],
        "rows": body,
    }, CONTENT, row_padding=FILE_PADDING if inventory or screen_map else 6)


def slug(text):
    # The inventory count is generated, not part of the Markdown heading.
    text = re.sub(r" \(\d+ files\)$", "", text)
    return re.sub(r"[^a-z0-9 -]", "", text.lower()).replace(" ", "-")


def contents_sections(pages):
    sections = []
    for number, blocks in enumerate(pages, 2):
        for block in blocks:
            if block.startswith(("## ", "### ")) and not block.endswith(" (continued)"):
                marks, title = block.split(" ", 1)
                item = {"title": title, "target": slug(title), "page": number}
                if marks == "##":
                    sections.append({**item, "children": []})
                else:
                    sections[-1]["children"].append(item)
    return sections


def code_block(pdf, lines, y):
    if lines[0] not in ("```sh", "```text", "```css", "```sql") or lines[-1] != "```":
        raise ValueError("Invalid code block: " + lines[0])
    code = lines[1:-1]
    # Indent commands under their instructions; keep example output at the body margin.
    indent = 18 if lines[0] == "```sh" else 0
    left, width = MARGIN + indent, CONTENT - indent
    size = min(10, (width - 20) / max(stringWidth(line, MONO, 1) for line in code))
    if size < 8:
        raise ValueError("Split long command: " + lines[1])
    height = len(code) * 12 + 11
    pdf.setFillColor(PANEL)
    pdf.rect(left, y - height, width, height, stroke=0, fill=1)
    pdf.setFillColor(ACCENT)
    pdf.rect(left, y - height, 2.4, height, stroke=0, fill=1)
    pdf.setFillColor(INK)
    pdf.setFont(MONO, size)
    for i, line in enumerate(code):
        pdf.drawString(left + 10, y - 14 - i * 12, line)
    return y - height


def architecture(pdf, y):
    """Follow three requests across the same WordPress installation."""
    columns = [(MARGIN, 140), (MARGIN + 166, 173), (MARGIN + 365, 155)]
    for (left, width), label in zip(columns, ("Entry point", "Plugin code", "Data or service")):
        pdf.setFillColor(ACCENT)
        pdf.setFont(BOLD, 10)
        pdf.drawCentredString(left + width / 2, y - 10, label)
    y -= 19
    for row in (
        (("WP-CLI", "Install and link"), ("Import", "Validate and match"), ("Plugin tables", "Index and local links")),
        (("Post metadata", "Manual or automatic"), ("Ingestion", "Generate and approve"), ("OpenAI and database", "Metadata and vectors")),
        (("Search page", "Shortcode or REST"), ("Search services", "Find and rank posts"), ("Plugin tables", "Plus OpenAI for Ask AI")),
    ):
        for i, ((left, width), (title, detail)) in enumerate(zip(columns, row)):
            pdf.setFillColor(PANEL)
            pdf.rect(left, y - 41, width, 41, fill=1, stroke=0)
            pdf.setFillColor(INK)
            pdf.setFont(BOLD, 10)
            pdf.drawCentredString(left + width / 2, y - 16, title)
            pdf.setFont(FONT, 9.5)
            pdf.drawCentredString(left + width / 2, y - 30, detail)
            if i:
                pdf.setStrokeColor(ACCENT)
                pdf.setLineWidth(1.1)
                pdf.line(left - 22, y - 20, left - 5, y - 20)
                for dy in (-4, 4):
                    pdf.line(left - 10, y - 20 + dy, left - 5, y - 20)
        y -= 48
    return y


def render_page(pdf, blocks, section, files):
    y = PAGE_TOP
    gap = 0
    if not blocks[0].startswith("## "):
        y = section_heading(pdf, section)

    for block in blocks:
        lines = block.splitlines()
        if block.startswith("#"):
            marks, title = block.split(" ", 1)
            level = len(marks)
            if "\n" in title or level not in (2, 3, 4):
                raise ValueError(block)
            if gap:
                y -= HEADING_SPACE_BEFORE
            if not title.endswith(" (continued)"):
                key = slug(title)
                pdf.bookmarkHorizontalAbsolute(key, y + 12)
                pdf.addOutlineEntry(title, key, level - 2)
            if level == 2:
                section = title
                y = section_heading(pdf, title, y)
                gap = 0
                continue
            flow = paragraph(escape(title), "task" if level == 3 else "h2")
            gap = 12 if level == 3 else HEADING_SPACE_AFTER
        else:
            y -= gap
            if block == "<!-- architecture -->":
                y, gap = architecture(pdf, y), 6
                continue
            if block.startswith("```"):
                y = code_block(pdf, lines, y)
                gap = 8
                continue
            if block.startswith("|"):
                flow, gap = table(lines, files), 10
            elif re.match(r"(-|\d+\.) ", block):
                items = [markup(line.split(" ", 1)[1], files) for line in lines]
                flow, gap = list_flow(items, block[0].isdigit(), CONTENT), 4
            elif len(lines) == 1:
                style = "note" if block.startswith("> ") else "body"
                flow, gap = paragraph(markup(block.removeprefix("> "), files), style), 8
            else:
                raise ValueError("Unsupported Markdown: " + block)
        _, height = flow.wrapOn(pdf, CONTENT, HEIGHT)
        y -= height
        flow.drawOn(pdf, MARGIN, y)

    if y < BODY_BOTTOM:
        raise ValueError(f"Page {pdf.getPageNumber()} overflows by {BODY_BOTTOM - y:.1f} points")
    return section


def build(source, output, version):
    text = source.read_text(encoding="utf-8")
    if f"**{PLUGIN_NAME} {version}**" not in text:
        raise ValueError(f"The guide must identify the plugin as {PLUGIN_NAME} {version}")
    heading, release, body = text.split("\n\n", 2)
    version_line, date = release.split(" | Revised ")
    guide = {"title": heading.removeprefix("# "), "date": date}

    # Markdown has its own compact directory. Derive the print contents from actual headings.
    body = re.sub(r"### Contents\n\n.*?\n\n", "", body, count=1, flags=re.S)
    pages = [re.split(r"\n\n+", page.strip()) for page in body.split("<!-- page -->")]
    files = {}
    if pages[-1][-1] == "<!-- source inventory -->":
        inventory_title, _ = pages.pop()
        files = source_inventory(ROOT / "wordpress-plugin/ehrman-blog-discovery")
        pages.extend(inventory_pages(files, inventory_title))
    has_contents = len(pages) > 1
    if not has_contents:
        pages[0].insert(0, "## " + guide["title"])
    pages[0].insert(1, version_line)
    first_page = 2 if has_contents else 1
    total = len(pages) + first_page - 1
    pdf = Canvas(str(output), pagesize=(WIDTH, HEIGHT), invariant=True)
    pdf.setTitle(guide["title"])
    pdf.setAuthor(PLUGIN_NAME)
    if has_contents:
        pdf_contents(pdf, guide, contents_sections(pages), total)
    section = None
    for number, blocks in enumerate(pages, first_page):
        section = render_page(pdf, blocks, section, files)
        pdf_footer(pdf, guide, number, total)
        if has_contents:
            pdf.linkRect("", "contents", (MARGIN, 17, MARGIN + 220, 36), thickness=0)
        pdf.showPage()
    pdf.save()


def build_guides(folder, version, developer_source=DEVELOPER_SOURCE):
    folder.mkdir(parents=True, exist_ok=True)
    build(developer_source, folder / DEVELOPER_PDF, version)
    build(TESTING_SOURCE, folder / TESTING_PDF, version)
    build(DESIGN_SOURCE, folder / DESIGN_PDF, version)


if __name__ == "__main__":
    plugin = ROOT / "wordpress-plugin/ehrman-blog-discovery/ehrman-blog-discovery.php"
    version = re.search(r"\* Version:\s+(\S+)", plugin.read_text(encoding="utf-8"))[1]
    build_guides(ROOT / "output/pdf", version)
