"""Render the handoff Markdown with ReportLab. Run from the repository root."""
from html import escape
from pathlib import Path
import re

from reportlab.lib.colors import HexColor
from reportlab.lib.pagesizes import letter
from reportlab.lib.styles import ParagraphStyle
from reportlab.pdfbase.pdfmetrics import stringWidth
from reportlab.pdfgen.canvas import Canvas
from reportlab.platypus import Paragraph, Table, TableStyle

ROOT = Path(__file__).resolve().parents[1]
W, H = letter
MARGIN = 44
WIDTH = W - 2 * MARGIN
INK, TEAL, MUTED = "#172e3c", "#0b635d", "#485f6b"
BOLD, NORMAL = "Helvetica-Bold", "Helvetica"


def paragraph(text, size=10.5, font=NORMAL, color=INK):
    html = re.sub(r"`([^`]+)`", r'<font name="Courier">\1</font>', escape(text))
    html = re.sub(r"\*\*(.+?)\*\*", r"<b>\1</b>", html)
    style = ParagraphStyle("body", fontName=font, fontSize=size, leading=size * 1.36,
                           textColor=HexColor(color), spaceAfter=0)
    return Paragraph(html, style)


def table(rows):
    # Manual tests need more room for actions and expected results than for test names.
    data = [[v.strip() for v in r.strip("|").split("|")] for r in rows]
    if len(data) < 3 or not all(re.fullmatch("-+", cell) for cell in data[1]):
        raise ValueError("Expected a Markdown table with a header separator")
    del data[1]
    if data[0] == ["Test", "What to do", "Expected result"]:
        widths = [94, 220, WIDTH - 314]
    elif len(data[0]) == 2:
        widths = [216, WIDTH - 216]
    elif data[0][0] == "Purpose":
        widths = [106, 261, WIDTH - 367]
    else:
        widths = [137, 217, WIDTH - 354]
    cells = [[paragraph(v, 9.4, NORMAL if i else BOLD, INK if i else "#ffffff")
              for v in row] for i, row in enumerate(data)]
    return Table(cells, colWidths=widths, style=TableStyle([
        ("BACKGROUND", (0, 0), (-1, 0), HexColor(INK)),
        ("ROWBACKGROUNDS", (0, 1), (-1, -1), [HexColor("#edf3f4"), HexColor("#f7f9fa")]),
        ("VALIGN", (0, 0), (-1, -1), "TOP"),
        ("TOPPADDING", (0, 0), (-1, -1), 5),
        ("BOTTOMPADDING", (0, 0), (-1, -1), 5),
    ]))


def slug(text):
    return re.sub(r"[^a-z0-9 -]", "", text.lower()).replace(" ", "-")


def render_page(pdf, page, destinations):
    y = H - 58

    def place(item, gap=7, indent=0):
        nonlocal y
        _, height = item.wrap(WIDTH - indent, H)
        item.drawOn(pdf, MARGIN + indent, y - height)
        y -= height + gap

    for block in re.split(r"\n\n+", page.strip()):
        lines = block.splitlines()
        if block.startswith("#"):
            marks, title = block.split(" ", 1)
            level = len(marks)
            if "\n" in title or level > 4:
                raise ValueError(block)
            if level <= 3:
                key = slug(title)
                pdf.bookmarkHorizontalAbsolute(key, y + 12)
                pdf.addOutlineEntry(title, key, level - 1)
            if y < H - 58:
                y -= 6
            size = {1: 27, 2: 21, 3: 15, 4: 12}[level]
            place(paragraph(title, size, BOLD, INK if level < 3 else TEAL), 5)
        elif block.startswith("```"):
            if lines[0] not in ("```sh", "```text", "```css") or lines[-1] != "```":
                raise ValueError(block)
            code = lines[1:-1]
            size = min(9.6, (WIDTH - 20) / max(stringWidth(line, "Courier", 1) for line in code))
            if size < 8:
                raise ValueError("Split long command: " + block)
            height = len(code) * 13 + 13
            pdf.setFillColor(HexColor("#edf3f4"))
            pdf.rect(MARGIN, y - height, WIDTH, height, stroke=0, fill=1)
            pdf.setFillColor(HexColor(TEAL))
            pdf.rect(MARGIN, y - height, 2.4, height, stroke=0, fill=1)
            pdf.setFillColor(HexColor(INK))
            pdf.setFont("Courier", size)
            for i, line in enumerate(code):
                pdf.drawString(MARGIN + 10, y - 15 - i * 13, line)
            y -= height + 9
        elif block.startswith("|"):
            place(table(lines), 10)
        elif block.startswith("1. ["):
            for line in lines:
                marker, label, key, summary = re.fullmatch(r"(\d+\.|    -) \[(.+?)\]\(#(.+?)\) \| (.+)", line).groups()
                is_step = marker == "    -"
                row_height = 20 if is_step else 25
                left = MARGIN + (14 if is_step else 0)
                pdf.setFillColor(HexColor(TEAL))
                pdf.setFont(NORMAL if is_step else BOLD, 10 if is_step else 11)
                pdf.drawString(left, y - 13, label if is_step else marker + "  " + label)
                pdf.drawRightString(W - MARGIN, y - 13, str(destinations[key]))
                pdf.setFont(NORMAL, 10)
                pdf.setFillColor(HexColor(MUTED))
                pdf.drawString(MARGIN + 183, y - 13, summary)
                pdf.linkRect("", key, (left, y - row_height + 3, W - MARGIN, y + 2), thickness=0)
                pdf.setStrokeColor(HexColor("#dbe5e7"))
                pdf.line(left, y - row_height + 3, W - MARGIN, y - row_height + 3)
                y -= row_height
        elif re.match(r"(-|\d+\.) ", block):
            for line in lines:
                label, content = line.split(" ", 1)
                pdf.setFillColor(HexColor(TEAL))
                pdf.setFont(BOLD, 10)
                pdf.drawString(MARGIN + 2, y - 10.5, label)
                place(paragraph(content), 5, 16)
        elif len(lines) == 1:
            place(paragraph(block))
        else:
            raise ValueError("Unsupported Markdown: " + block)
    if y < 42:
        raise ValueError(f"Page {pdf.getPageNumber()} overflows by {42-y:.1f} points")


def build(source, output, version):
    text = source.read_text(encoding="utf-8")
    if f"**Ehrman Blog Discovery {version}**" not in text:
        raise ValueError("Guide and plugin versions differ")
    pages = text.split("<!-- page -->")
    destinations = {slug(title): n for n, page in enumerate(pages, 1)
                    for title in re.findall(r"^#{2,3} (.+)$", page, re.M)}
    pdf = Canvas(str(output), pagesize=letter, invariant=True)
    pdf.setTitle("Ehrman Blog Developer Guide")
    pdf.setAuthor("Ehrman Blog Discovery")
    for n, page in enumerate(pages, 1):
        pdf.setFillColor(HexColor(TEAL))
        pdf.setFont(BOLD, 9)
        pdf.drawString(MARGIN, H - 32, "EHRMAN BLOG   /   DEVELOPER GUIDE")
        pdf.drawRightString(W - MARGIN, H - 32, "PLUGIN   " + version)
        pdf.setStrokeColor(HexColor("#bccfd1"))
        for pos in (H - 41, 39):
            pdf.line(MARGIN, pos, W - MARGIN, pos)
        pdf.drawString(MARGIN, 23, "Contents")
        pdf.linkRect("", "1-introduction", (MARGIN, 17, MARGIN + 60, 36), thickness=0)
        pdf.drawRightString(W - MARGIN, 23, f"{n}   /   {len(pages)}")
        render_page(pdf, page, destinations)
        pdf.showPage()
    pdf.save()


if __name__ == "__main__":
    source = ROOT / "docs/wordpress_developer_handoff_package.md"
    plugin = ROOT / "wordpress-plugin/ehrman-blog-discovery/ehrman-blog-discovery.php"
    version = re.search(r"\* Version:\s+(\S+)", plugin.read_text(encoding="utf-8"))[1]
    build(source, ROOT / "output/pdf/Ehrman-Blog-Developer-Guide.pdf", version)
