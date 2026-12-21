"""Render the editable project delivery report to a matching PDF."""

from pathlib import Path
from xml.sax.saxutils import escape

from docx import Document
from docx.oxml.ns import qn
from docx.table import Table as WordTable
from docx.text.paragraph import Paragraph as WordParagraph
from PIL import Image as PILImage
from reportlab.lib import colors
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle
from reportlab.platypus import Image, LongTable, PageBreak, Paragraph, SimpleDocTemplate, Spacer, TableStyle


ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / "Plan and Management of the Project" / "ScholarAIMS_Project_Delivery_Report_2026.docx"
OUTPUT = SOURCE.with_suffix(".pdf")
LOGO = ROOT / "student_management" / "assets" / "img" / "scholaraims_logo.png"

NAVY = colors.HexColor("#112643")
BLUE = colors.HexColor("#1b5eb8")
GREY = colors.HexColor("#536579")
WIDTH = A4[0] - 2 * 48

body = ParagraphStyle("body", fontName="Helvetica", fontSize=9.1, leading=12.4,
                      textColor=NAVY, spaceAfter=5)
subtitle = ParagraphStyle("subtitle", parent=body, fontSize=11, leading=14,
                          textColor=BLUE, spaceAfter=10)
title = ParagraphStyle("title", parent=body, fontName="Helvetica-Bold", fontSize=24,
                       leading=28, spaceAfter=12)
h1 = ParagraphStyle("h1", parent=body, fontName="Helvetica-Bold", fontSize=14,
                    leading=17, spaceBefore=12, spaceAfter=7, keepWithNext=True)
h2 = ParagraphStyle("h2", parent=body, fontName="Helvetica-Bold", fontSize=10.5,
                    leading=13, textColor=BLUE, spaceBefore=10, spaceAfter=5,
                    keepWithNext=True)
cell_style = ParagraphStyle("cell", parent=body, fontSize=7.7, leading=10, spaceAfter=0)
header_style = ParagraphStyle("header", parent=cell_style, fontName="Helvetica-Bold",
                              textColor=colors.white)


def clean(value):
    return escape(value.replace("—", "-").replace("–", "-").replace("•", "-"))


def page_frame(canvas, report):
    canvas.setStrokeColor(colors.HexColor("#cbd5e1"))
    canvas.line(48, 811, A4[0] - 48, 811)
    canvas.setFillColor(BLUE)
    canvas.setFont("Helvetica-Bold", 8)
    canvas.drawRightString(A4[0] - 48, 818, "SCHOLARAIMS  |  PROJECT DELIVERY REPORT")
    canvas.setFillColor(GREY)
    canvas.setFont("Helvetica", 8)
    canvas.drawRightString(A4[0] - 48, 29, f"Page {report.page}")


def column_widths(first, count):
    if count == 2:
        return [WIDTH * .32, WIDTH * .68] if first in {"Project period", "JAN-JUL"} else [WIDTH * .235, WIDTH * .765]
    if count == 3:
        if first == "Team member":
            return [WIDTH * .20, WIDTH * .33, WIDTH * .47]
        if first == "Period":
            return [WIDTH * .18, WIDTH * .48, WIDTH * .34]
        if first == "Group":
            return [WIDTH * .21, WIDTH * .20, WIDTH * .59]
        return [WIDTH * .20, WIDTH * .48, WIDTH * .32]
    return [WIDTH / count] * count


document = Document(SOURCE)
story = []
for element in document.element.body.iterchildren():
    if element.tag == qn("w:p"):
        para = WordParagraph(element, document)
        if element.xpath('.//w:br[@w:type="page"]'):
            story.append(PageBreak())
            continue
        if element.xpath(".//w:drawing"):
            with PILImage.open(LOGO) as bitmap:
                w, h = bitmap.size
            story.append(Image(str(LOGO), width=175, height=175 * h / w))
            story.append(Spacer(1, 14))
            continue
        if not para.text.strip():
            story.append(Spacer(1, 4))
            continue
        content = "".join(("<b>" if run.bold else "") + clean(run.text).replace("\n", "<br/>") + ("</b>" if run.bold else "") for run in para.runs)
        style_name = para.style.name
        style = {"Title": title, "Subtitle": subtitle, "Heading 1": h1, "Heading 2": h2}.get(style_name, body)
        if style_name == "List Bullet":
            content = "&bull;  " + content
        story.append(Paragraph(content, style))
    elif element.tag == qn("w:tbl"):
        source = WordTable(element, document)
        raw = [[cell.text for cell in row.cells] for row in source.rows]
        if not raw:
            continue
        first = raw[0][0]
        header = first in {"Team member", "Period", "Group", "Area", "Date / author"}
        values = [[Paragraph(clean(value).replace("\n", "<br/>"), header_style if header and row_index == 0 else cell_style)
                   for value in row] for row_index, row in enumerate(raw)]
        result = LongTable(values, colWidths=column_widths(first, len(raw[0])),
                           repeatRows=1 if header else 0, hAlign="LEFT", splitByRow=1)
        format_rules = [
            ("VALIGN", (0, 0), (-1, -1), "MIDDLE"),
            ("GRID", (0, 0), (-1, -1), .35, colors.HexColor("#cbd5e1")),
            ("LEFTPADDING", (0, 0), (-1, -1), 5),
            ("RIGHTPADDING", (0, 0), (-1, -1), 5),
            ("TOPPADDING", (0, 0), (-1, -1), 4),
            ("BOTTOMPADDING", (0, 0), (-1, -1), 4),
        ]
        if header:
            format_rules.append(("BACKGROUND", (0, 0), (-1, 0), NAVY))
        if first in {"Project period", "JAN-JUL"}:
            format_rules.append(("BACKGROUND", (0, 0), (0, -1), colors.HexColor("#eaf2fc")))
        if len(raw) == 1 and len(raw[0]) == 3:
            format_rules.append(("BACKGROUND", (0, 0), (-1, 0), colors.HexColor("#eaf2fc")))
        result.setStyle(TableStyle(format_rules))
        story.extend([result, Spacer(1, 6)])

SimpleDocTemplate(str(OUTPUT), pagesize=A4, leftMargin=48, rightMargin=48,
                  topMargin=48, bottomMargin=45, title="ScholarAIMS Project Delivery Report").build(
                      story, onFirstPage=page_frame, onLaterPages=page_frame)
print(OUTPUT)
