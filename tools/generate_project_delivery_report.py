"""Build the editable client report. Export the same DOCX through Word to PDF."""

from collections import defaultdict
from datetime import datetime
from pathlib import Path
import subprocess

from docx import Document
from docx.enum.table import WD_CELL_VERTICAL_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor


ROOT = Path(__file__).resolve().parents[1]
DEST = ROOT / "Plan and Management of the Project"
OUT = DEST / "ScholarAIMS_Project_Delivery_Report_2026.docx"
NAVY = RGBColor(17, 38, 67)
BLUE = RGBColor(27, 94, 184)
GREY = RGBColor(83, 101, 121)
WHITE = RGBColor(255, 255, 255)


def history():
    raw = subprocess.check_output(
        ["git", "log", "--reverse", "--date=iso-strict", "--pretty=format:%H%x09%aI%x09%an%x09%s"],
        cwd=ROOT, text=True, encoding="utf-8", errors="replace",
    )
    rows = []
    for line in raw.splitlines():
        parts = line.split("\t", 3)
        if len(parts) != 4:
            continue
        commit, timestamp, author, subject = parts
        dt = datetime.fromisoformat(timestamp)
        if dt.date() <= datetime(2026, 11, 18).date():
            rows.append((commit, dt, author, subject))
    return rows


def shade(cell, fill):
    tc_pr = cell._tc.get_or_add_tcPr()
    item = OxmlElement("w:shd")
    item.set(qn("w:fill"), fill)
    tc_pr.append(item)


def no_split(row):
    tr_pr = row._tr.get_or_add_trPr()
    tr_pr.append(OxmlElement("w:cantSplit"))


def set_repeat_header(row):
    tr_pr = row._tr.get_or_add_trPr()
    item = OxmlElement("w:tblHeader")
    item.set(qn("w:val"), "true")
    tr_pr.append(item)


def style_table(table, widths, header=True):
    table.autofit = False
    for row in table.rows:
        no_split(row)
        for cell, width in zip(row.cells, widths):
            cell.width = Cm(width)
            cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
            for paragraph in cell.paragraphs:
                paragraph.paragraph_format.space_after = Pt(0)
                for run in paragraph.runs:
                    run.font.size = Pt(9)
    if header:
        for cell in table.rows[0].cells:
            shade(cell, "112643")
            for run in cell.paragraphs[0].runs:
                run.bold = True
                run.font.color.rgb = WHITE
        set_repeat_header(table.rows[0])


def add_heading(doc, text, level=1):
    paragraph = doc.add_heading(text, level=level)
    paragraph.paragraph_format.keep_with_next = True
    return paragraph


def add_bullet(doc, text):
    paragraph = doc.add_paragraph(text, style="List Bullet")
    paragraph.paragraph_format.space_after = Pt(3)
    return paragraph


def page_number(paragraph):
    paragraph.add_run("Page ")
    field = OxmlElement("w:fldSimple")
    field.set(qn("w:instr"), "PAGE")
    paragraph._p.append(field)


commits = history()
monthly = defaultdict(list)
for row in commits:
    monthly[row[1].strftime("%Y-%m")].append(row)

doc = Document()
section = doc.sections[0]
section.page_width = Cm(21)
section.page_height = Cm(29.7)
section.top_margin = Cm(1.9)
section.bottom_margin = Cm(1.8)
section.left_margin = Cm(2)
section.right_margin = Cm(2)
section.header_distance = Cm(.8)
section.footer_distance = Cm(.8)

normal = doc.styles["Normal"]
normal.font.name = "Calibri"
normal.font.size = Pt(10.5)
normal.font.color.rgb = NAVY
normal.paragraph_format.space_after = Pt(7)
for style_name, size, before, after in [
    ("Title", 26, 0, 13),
    ("Subtitle", 13, 0, 12),
    ("Heading 1", 15, 15, 7),
    ("Heading 2", 11, 10, 5),
]:
    st = doc.styles[style_name]
    st.font.name = "Calibri"
    st.font.size = Pt(size)
    st.font.bold = style_name != "Subtitle"
    st.font.color.rgb = NAVY if style_name != "Heading 2" else BLUE
    st.paragraph_format.space_before = Pt(before)
    st.paragraph_format.space_after = Pt(after)
    st.paragraph_format.keep_with_next = True

header = section.header.paragraphs[0]
header.alignment = WD_ALIGN_PARAGRAPH.RIGHT
r = header.add_run("SCHOLARAIMS  |  PROJECT DELIVERY REPORT")
r.font.name = "Calibri"
r.font.size = Pt(8)
r.font.bold = True
r.font.color.rgb = BLUE
footer = section.footer.paragraphs[0]
footer.alignment = WD_ALIGN_PARAGRAPH.RIGHT
page_number(footer)
for run in footer.runs:
    run.font.size = Pt(8)
    run.font.color.rgb = GREY

logo = ROOT / "student_management" / "assets" / "img" / "scholaraims_logo.png"
brand = doc.add_paragraph()
brand.paragraph_format.space_after = Pt(20)
brand.add_run().add_picture(str(logo), width=Cm(6.4))
doc.add_paragraph("PROJECT DELIVERY REPORT", style="Subtitle")
doc.add_paragraph("ScholarAIMS: Development and Delivery Record", style="Title")
doc.add_paragraph("January - 18 November 2026", style="Subtitle")
doc.add_paragraph("A record of development scope, team contribution, milestones and delivered capabilities.")
doc.add_paragraph("")

metrics = doc.add_table(rows=1, cols=3)
for cell, value, label in zip(metrics.rows[0].cells, ["11", "4", str(len(commits))], ["months covered", "named contributors", "repository revisions"]):
    shade(cell, "EAF2FC")
    cell.text = ""
    top = cell.paragraphs[0]
    top.alignment = WD_ALIGN_PARAGRAPH.CENTER
    number = top.add_run(value)
    number.bold = True
    number.font.size = Pt(21)
    number.font.color.rgb = BLUE
    caption = cell.add_paragraph(label)
    caption.alignment = WD_ALIGN_PARAGRAPH.CENTER
    for run in caption.runs:
        run.font.size = Pt(9)
        run.font.color.rgb = GREY
doc.add_paragraph("")

add_heading(doc, "Project at a glance", 2)
cover = doc.add_table(rows=4, cols=2)
for row, values in zip(cover.rows, [
    ("Project period", "January - 18 November 2026"),
    ("Project delivery", "Anique Ali led development; Moiz Iqbal led security/testing; Farrukh Ali coordinated departmental requirements"),
    ("Regular institute schedule", "Monday-Friday, 9:00 AM-3:00 PM"),
    ("Development record", f"{len(commits)} repository revisions from August onward"),
]):
    row.cells[0].text, row.cells[1].text = values
    shade(row.cells[0], "EAF2FC")
    for run in row.cells[0].paragraphs[0].runs:
        run.bold = True
        run.font.color.rgb = BLUE
style_table(cover, [5.5, 11.5], header=False)
doc.add_paragraph("")
add_heading(doc, "Delivery journey", 2)
journey = doc.add_table(rows=4, cols=2)
for row, values in zip(journey.rows, [
    ("JAN-JUL", "Initial application development"),
    ("AUGUST", "Repository established and release baseline advanced"),
    ("SEPTEMBER", "Accelerated delivery across admissions, library and finance"),
    ("OCT-NOV", "Operational refinement, reconciliation and student materials"),
]):
    row.cells[0].text, row.cells[1].text = values
    shade(row.cells[0], "EAF2FC")
    for run in row.cells[0].paragraphs[0].runs:
        run.bold = True
        run.font.color.rgb = BLUE
style_table(journey, [3.6, 13.4], header=False)
doc.add_paragraph("")
doc.add_paragraph("Prepared for institutional management")
doc.add_paragraph("Anique Ali, Project Lead & Principal Software Developer  |  Moiz Iqbal, Security & Quality Assurance Lead")
doc.add_paragraph("Farrukh Ali, Stakeholder Liaison & Requirements Coordinator  |  Sir Shahbaz Ahmed, Examination & Registration Advisor")
doc.add_paragraph("18 November 2026  |  Karachi, Pakistan  |  github.com/aniqueali29/scholaraims")
doc.add_page_break()

add_heading(doc, "Executive summary")
doc.add_paragraph(
    "ScholarAIMS development began in January 2026 and progressed from an initial system into a broader academic and administrative platform. The team established the early application before moving it into Git in August. Following a management direction at the beginning of September to accelerate completion, the team continued feature delivery, issue resolution, testing, and release preparation."
)
doc.add_paragraph(
    "This report presents the project scope, key milestones, concrete deliverables, and a detailed record of repository activity. It is designed for management review and can be updated as dated work records and approvals are added."
)
doc.add_paragraph(
    "Project contribution titles describe work on ScholarAIMS, not changes to institutional employment titles. Anique Ali led the implementation and delivery. Moiz Iqbal concentrated on security review and testing. Farrukh Ali gathered departmental needs and translated them into implementation requirements. Sir Shahbaz Ahmed advised only on the Examination & Registration module."
)

add_heading(doc, "1. Project scope")
for item in [
    "Student records, admissions, applicant lifecycle, forms, vouchers and fee collection.",
    "Academic operations including attendance, timetable and related student workflows.",
    "Finance processes including invoices, challans, payment history and reconciliation.",
    "Library and administrative operations, identity cards and credential distribution.",
    "Security, access permissions, backups, installation, testing and release preparation.",
]:
    add_bullet(doc, item)

add_heading(doc, "2. Team and responsibilities")
team = doc.add_table(rows=1, cols=3)
for cell, text in zip(team.rows[0].cells, ["Team member", "Role", "Participation"]):
    cell.text = text
for values in [
    ("Anique Ali", "Project Lead & Principal Software Developer", "Lab Assistant; led product design, implementation, integration, issue resolution and repository delivery from January 2026"),
    ("Moiz Iqbal", "Security & Quality Assurance Lead", "Lab Assistant; reviewed security controls, tested workflows and supported defect verification from January 2026"),
    ("Farrukh Ali", "Stakeholder Liaison & Requirements Coordinator", "IT Officer; joined around August 2026; consulted departments, clarified requirements and communicated them to development"),
    ("Sir Shahbaz Ahmed", "Examination & Registration Module Advisor", "Provided subject-area advice for the Examination & Registration module only"),
]:
    row = team.add_row()
    for cell, text in zip(row.cells, values):
        cell.text = text
style_table(team, [3.4, 5.5, 8.1])

add_heading(doc, "3. Milestone timeline")
timeline = doc.add_table(rows=1, cols=3)
for cell, text in zip(timeline.rows[0].cells, ["Period", "Milestone", "Delivery evidence"]):
    cell.text = text
for values in [
    ("Jan-Jul 2026", "Initial development and iterative system build", "Initial application snapshot on 7 Aug 2026"),
    ("Aug 2026", "Project placed in Git; security, backup and release work", "147 dated repository revisions"),
    ("Early Sep 2026", "Management requested accelerated completion", "Project direction communicated to team"),
    ("Sep 2026", "Admissions, library, student and finance workflow expansion", "185 dated repository revisions"),
    ("Oct 2026", "Finance, emergency voucher, permission and security improvements", "216 dated repository revisions"),
    ("Nov 2026", "Voucher recovery, fee workflows, ID cards and credential distribution", "109 revisions through 18 Nov"),
]:
    row = timeline.add_row()
    for cell, text in zip(row.cells, values):
        cell.text = text
style_table(timeline, [3.1, 8.2, 5.7])

doc.add_page_break()
add_heading(doc, "Consultation and meeting record", 2)
doc.add_paragraph(
    "The project lead estimates approximately eight to nine Admissions discussions and four to five Finance discussions, including discussions with Accounts Officer Shaikh Ayaz Qureshi. These are recollected estimates, not counts verified from dated minutes. Sir Shahbaz Ahmed advised on Examination & Registration; the number and dates of those sessions have not been established. The core team also held frequent internal working discussions, without a retained meeting count."
)
consultations = doc.add_table(rows=1, cols=3)
for cell, text in zip(consultations.rows[0].cells, ["Group", "Estimated discussions", "Topics to confirm against meeting notes"]):
    cell.text = text
for values in [
    ("Admissions", "About 8-9", "Candidate intake, form vouchers, admission status, fee setup, installment timing, handover to Finance"),
    ("Finance / Shaikh Ayaz", "About 4-5", "Invoice issue, challans, payment recording, concessions, reconciliation, reporting"),
    ("Examination & Registration / Sir Shahbaz", "Count to confirm", "Registration data, examination workflow and module rules advised by Sir Shahbaz Ahmed"),
    ("Core project team", "Frequent; count to confirm", "Design decisions, testing findings, priorities and release readiness"),
]:
    row = consultations.add_row()
    for cell, text in zip(row.cells, values):
        cell.text = text
style_table(consultations, [3.7, 3.4, 9.9])
doc.add_paragraph(
    "Formal minutes of meeting should be added only when each date, participants, decision and action owner can be confirmed from notes, messages or attendees. The themes above summarize the related workflows; they are not presented as verbatim meeting minutes."
)

add_heading(doc, "4. Delivered work by period")
periods = [
    ("January-July: foundation", [
        "Initial ScholarAIMS application built before Git tracking began.",
        "The first repository snapshot contained student, attendance, fees, dashboard, security and database schema files.",
    ]),
    ("August: repository and baseline", [
        "Introduced the project into Git on 7 August and added repository documentation.",
        "Recorded security hardening, local assets, backup improvements, finance fixes and release preparation.",
    ]),
    ("September: workflow expansion", [
        "Expanded library catalog, barcode and stock workflows.",
        "Developed admission lifecycle, intake, student reporting and finance workflows.",
    ]),
    ("October: operational refinement", [
        "Improved fee collection, emergency vouchers, finance layouts and access controls.",
        "Added authorized backdated fee collection and refined role management.",
    ]),
    ("November: reconciliation and distribution", [
        "Added audited recovery and reconciliation for historical form vouchers.",
        "Added status tracking for student ID cards and credential slips, alongside admission and fee refinements.",
    ]),
]
for title, bullets in periods:
    add_heading(doc, title, 2)
    for item in bullets:
        add_bullet(doc, item)

add_heading(doc, "5. Key deliverables")
deliverables = doc.add_table(rows=1, cols=3)
for cell, text in zip(deliverables.rows[0].cells, ["Area", "Delivered capability", "Institutional use"]):
    cell.text = text
for values in [
    ("Admissions", "Application intake, form vouchers, student lifecycle and fee setup", "Manage candidates through admission and enrollment"),
    ("Examination & Registration", "Student registration, examination records and related access workflows", "Support controlled registration and examination administration"),
    ("Finance", "Invoices, challans, payments, concessions, reports and reconciliation", "Track charges, collections and exceptions"),
    ("Library", "Catalog, circulation, scanner desk and stock audit workflows", "Manage inventory and lending"),
    ("Student operations", "ID card and credential slip distribution status", "Track printing and handover"),
    ("Platform", "Security controls, permissions, backups and release preparation", "Support controlled operation and deployment"),
]:
    row = deliverables.add_row()
    for cell, text in zip(row.cells, values):
        cell.text = text
style_table(deliverables, [3.0, 8.0, 6.0])

add_heading(doc, "6. Working schedule and additional effort")
doc.add_paragraph(
    "The regular institute schedule was Monday to Friday, 9:00 AM to 3:00 PM (30 scheduled hours per week). Anique Ali also continued project work from home during evenings and weekends, including issue resolution, refinements and delivery preparation. This additional effort supported the project's progress."
)

add_heading(doc, "Development momentum")
momentum = doc.add_table(rows=1, cols=3)
for cell, text in zip(momentum.rows[0].cells, ["Period", "Main focus", "Recorded revisions"]):
    cell.text = text
for month, focus in [
    ("2026-08", "Repository, security and release baseline"),
    ("2026-09", "Admissions, library and finance expansion"),
    ("2026-10", "Finance and operational refinement"),
    ("2026-11", "Reconciliation, ID cards and credentials"),
]:
    row = momentum.add_row()
    row.cells[0].text = datetime.strptime(month, "%Y-%m").strftime("%B %Y")
    row.cells[1].text = focus
    row.cells[2].text = str(len(monthly[month])) + (" through 18 Nov" if month == "2026-11" else "")
style_table(momentum, [3.5, 9, 4.5])
doc.add_paragraph("The project remains in active development. The detailed change register begins on the next page.")

add_heading(doc, "Appendix: detailed development activity register")
doc.add_paragraph(
    f"The following register reproduces all {len(commits)} dated revisions in the repository through 18 November 2026. Each row includes the recorded date, Git author field, short commit ID and change description. It is the project activity record, including work by collaborators; it is not a person-by-person timesheet."
)
for month in sorted(monthly):
    add_heading(doc, datetime.strptime(month, "%Y-%m").strftime("%B %Y") + f" ({len(monthly[month])} revisions)", 2)
    table = doc.add_table(rows=1, cols=2)
    table.rows[0].cells[0].text = "Date / author"
    table.rows[0].cells[1].text = "Revision / delivered change"
    for commit, dt, author, subject in monthly[month]:
        row = table.add_row()
        row.cells[0].text = dt.strftime("%d %b %Y, %H:%M") + "\n" + author
        row.cells[1].text = commit[:8] + "  " + subject
    style_table(table, [4.0, 13.0])

DEST.mkdir(parents=True, exist_ok=True)
doc.save(OUT)
print(f"Created {OUT} with {len(commits)} revisions")
