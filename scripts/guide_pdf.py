"""PDF styles and navigation shared by the Ehrman Blog guides."""

import html
from pathlib import Path

from reportlab.lib import colors
from reportlab.lib.styles import ParagraphStyle
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.platypus import ListFlowable, ListItem, Paragraph, Table, TableStyle

WIDTH, HEIGHT = 612, 792
PLUGIN_NAME = "Ehrman Blog Search"
MARGIN = 46
CONTENT = WIDTH - 2 * MARGIN
INK = colors.HexColor("#222b32")
MUTED = colors.HexColor("#586570")
ACCENT = colors.HexColor("#176b72")
RULE = colors.HexColor("#cbd4d8")
PANEL = colors.HexColor("#eef4f4")
PAGE_TOP = 766
BODY_BOTTOM = 51
HEADING_SPACE_BEFORE = 18
HEADING_SPACE_AFTER = 6


def register_fonts():
    fonts = Path("C:/Windows/Fonts")
    if (fonts / "arial.ttf").exists():
        for name, filename in [("Guide", "arial.ttf"), ("Guide-Bold", "arialbd.ttf"), ("Guide-Italic", "ariali.ttf")]:
            pdfmetrics.registerFont(TTFont(name, str(fonts / filename)))
        pdfmetrics.registerFontFamily("Guide", normal="Guide", bold="Guide-Bold", italic="Guide-Italic", boldItalic="Guide-Bold")
        return "Guide", "Guide-Bold"
    return "Helvetica", "Helvetica-Bold"


FONT, BOLD = register_fonts()
STYLES = {
    "section": ParagraphStyle("Section", fontName=BOLD, fontSize=24, leading=29, textColor=ACCENT),
    "task": ParagraphStyle("Task", fontName=BOLD, fontSize=18, leading=22, textColor=INK),
    "body": ParagraphStyle("Body", fontName=FONT, fontSize=10.5, leading=14.5, textColor=INK),
    "h2": ParagraphStyle("Heading", fontName=BOLD, fontSize=13, leading=17, textColor=ACCENT),
    "intro": ParagraphStyle("Intro", fontName=FONT, fontSize=11, leading=15, textColor=MUTED),
    "caption": ParagraphStyle("Caption", fontName=FONT, fontSize=8.5, leading=11, textColor=MUTED),
    "note": ParagraphStyle("Note", fontName=FONT, fontSize=9.5, leading=13, textColor=MUTED),
    "cell": ParagraphStyle("Cell", fontName=FONT, fontSize=10, leading=13.5, textColor=INK),
    "head": ParagraphStyle("TableHeading", fontName=BOLD, fontSize=10, leading=13, textColor=ACCENT),
}


def paragraph(text, style="body"):
    return Paragraph(text, STYLES[style])


def list_flow(items, numbered, width, start=1):
    return ListFlowable(
        [ListItem(paragraph(text), spaceAfter=7) for text in items],
        bulletType="1" if numbered else "bullet", start=str(start) if numbered else None,
        leftIndent=17, bulletFontName=FONT, bulletFontSize=10, bulletColor=ACCENT,
        bulletOffsetY=0, spaceAfter=0,
    )


def table_flow(block, width, row_padding=7):
    data = [[paragraph(value, "head") for value in block["headers"]]]
    data.extend([[paragraph(value, "cell") for value in row] for row in block["rows"]])
    table = Table(data, colWidths=[width * part for part in block["widths"]], hAlign="LEFT")
    table.setStyle(TableStyle([
        ("VALIGN", (0, 0), (-1, -1), "TOP"),
        ("LEFTPADDING", (0, 0), (-1, -1), 7), ("RIGHTPADDING", (0, 0), (-1, -1), 7),
        ("TOPPADDING", (0, 0), (-1, -1), row_padding),
        ("BOTTOMPADDING", (0, 0), (-1, -1), row_padding),
        ("BACKGROUND", (0, 0), (-1, 0), PANEL),
        ("LINEBELOW", (0, 0), (-1, -1), 0.4, RULE),
    ]))
    return table


def section_heading(c, title, y=PAGE_TOP):
    section = paragraph(html.escape(title), "section")
    _, height = section.wrap(CONTENT, HEIGHT)
    section.drawOn(c, MARGIN, y - height)
    y -= height + 9
    c.setStrokeColor(RULE)
    c.setLineWidth(0.6)
    c.line(MARGIN, y, WIDTH - MARGIN, y)
    return y - 12


def pdf_footer(c, guide, page_number, total_pages):
    c.setStrokeColor(RULE)
    c.line(MARGIN, 39, WIDTH - MARGIN, 39)
    c.setFillColor(MUTED)
    c.setFont(FONT, 8)
    c.drawString(MARGIN, 25, guide["title"] + " | " + guide["date"])
    c.drawRightString(WIDTH - MARGIN, 25, f'{page_number} / {total_pages}')


def pdf_contents(c, guide, sections, total_pages):
    c.bookmarkPage("contents")
    c.addOutlineEntry("Table of Contents", "contents", 0)
    y = PAGE_TOP
    for text, style in ((guide["title"], "task"), ("Table of Contents", "section")):
        flow = paragraph(html.escape(text), style)
        _, height = flow.wrap(CONTENT, HEIGHT)
        flow.drawOn(c, MARGIN, y - height)
        y -= height + 16
    rows = [[paragraph("Section", "head"), paragraph("Page", "head")]]
    # Keep longer contents on one page without reducing the type size.
    count = sum(1 + len(s["children"]) for s in sections)
    compact = count > 30
    pad = 1.25 if compact else 3
    if count > 35:
        pad = 0.9
    elif 28 < count <= 30:
        pad = 2.25
    styles = [
        ("VALIGN", (0, 0), (-1, -1), "TOP"),
        ("LEFTPADDING", (0, 0), (-1, -1), 0),
        ("RIGHTPADDING", (0, 0), (-1, -1), 0),
        ("TOPPADDING", (0, 0), (-1, -1), pad),
        ("BOTTOMPADDING", (0, 0), (-1, -1), pad),
        ("LINEBELOW", (0, 0), (-1, 0), 0.6, RULE),
    ]
    page_style = ParagraphStyle("ContentsPage", parent=STYLES["cell"], alignment=2)
    for section in sections:
        for level, item in [(0, section), *((1, child) for child in section["children"])]:
            row_number = len(rows)
            title = html.escape(item["title"])
            if level == 0:
                title = f'<b>{title}</b>'
                styles.append(("TOPPADDING", (0, row_number), (-1, row_number), 5 if compact else 11))
            else:
                styles.append(("LEFTPADDING", (0, row_number), (0, row_number), 16))
            rows.append([
                paragraph(f'<a href="#{item["target"]}">{title}</a>', "cell"),
                Paragraph(f'<a href="#{item["target"]}">{item["page"]}</a>', page_style),
            ])
    table = Table(rows, colWidths=[CONTENT - 42, 42])
    table.setStyle(TableStyle(styles))
    _, height = table.wrapOn(c, CONTENT, HEIGHT)
    if y - height < BODY_BOTTOM:
        raise ValueError("Table of Contents exceeds one page")
    table.drawOn(c, MARGIN, y - height)
    pdf_footer(c, guide, 1, total_pages)
    c.showPage()
    return {"page": 1, "free_space_pt": round(y - height - 48, 1)}
