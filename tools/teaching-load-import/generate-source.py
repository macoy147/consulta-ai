from pathlib import Path
import json
import os
from reportlab.pdfgen import canvas
from reportlab.lib.colors import HexColor
from pypdf import PdfReader

root = Path(os.environ['FACULTY_IMPORT_E2E_FIXTURE']).resolve()
assert os.environ.get('FACULTY_IMPORT_E2E_DISPOSABLE') == '1'
assert root.as_posix().endswith('/.tmp/faculty-import-acceptance-20260924/browser')
expected = json.loads((root / "expected.json").read_text(encoding="utf-8"))
assert expected["fixture_only"] and expected["port"] == 8380
output = root / "source" / "teaching-load-two-page.pdf"
if output.exists():
    raise SystemExit("Existing source is preserved. Prepare a new fixture to regenerate.")
page_size = (1200, 800)
c = canvas.Canvas(str(output), pagesize=page_size, pageCompression=1)
c.setTitle("Fictional Teaching Load Acceptance Record")
c.setAuthor("CONSULTA.AI Test Fixture")

def text(x, y, value, size=18, bold=False, color="#1F2937"):
    c.setFillColor(HexColor(color))
    c.setFont("Helvetica-Bold" if bold else "Helvetica", size)
    c.drawString(x, y, value)

def footer(page):
    text(40, 42, "Invented Faculty identity, subjects and schedules. No institutional branding or signature.", 12, color="#475569")
    text(1090, 42, f"{page} / 2", 12, color="#475569")

text(60, 690, "FICTIONAL ACCEPTANCE RECORD", 24, True)
text(60, 620, "Teaching-load document packet", 30, True)
text(60, 565, "Page 2 contains the teaching-load record.", 21)
text(60, 515, "This page verifies selection of a PDF page before recognition.", 18)
text(60, 460, "All content belongs to an isolated software test fixture.", 18)
footer(1)
c.showPage()

text(40, 756, "FICTIONAL ACCEPTANCE RECORD", 17, True, "#475569")
text(470, 714, "TEACHING LOAD", 30, True)
labels = {"faculty_name":"Faculty name", "faculty_id":"Faculty ID", "department":"Department", "semester":"Semester", "school_year":"School year"}
for index, (field, label) in enumerate(labels.items()):
    text(40, 660-index*32, label + ":", 18, True)
    text(215, 660-index*32, expected["fields"][field], 18)

columns = [("EDP CODE",130),("SUBJECT",150),("TYPE",80),("UNITS",80),("SECTION",110),("DAYS",100),("TIME",230),("ROOM",140)]
keys = ["edp_code","subject_code","type","units","section","days","time","room"]
table_top, header_height, row_height = 454, 44, 59
c.setFillColor(HexColor("#E2E8F0"));c.rect(40,table_top-header_height,1120,header_height,fill=1,stroke=0)
x=40
for label,width in columns:
    text(x+12,table_top-28,label,14,True);x+=width
for index,row in enumerate(expected["subjects"]):
    top=table_top-header_height-index*row_height
    if index%2==0:
        c.setFillColor(HexColor("#F8FAFC"));c.rect(40,top-row_height,1120,row_height,fill=1,stroke=0)
    x=40
    for key,(_,width) in zip(keys,columns):
        text(x+12,top-35,row[key],18);x+=width
    c.setStrokeColor(HexColor("#CBD5E1"));c.line(40,top-row_height,1160,top-row_height)
text(40,130,"Source rows: 4",15,True)
text(40,100,"Repeated EDP rows represent distinct meetings of the same teaching assignment.",13)
footer(2)
c.save()
reader=PdfReader(output)
assert len(reader.pages)==2
page_text=reader.pages[1].extract_text()
for value in expected["fields"].values():
    assert value in page_text, value
assert page_text.count("00071")==2
assert "00072" in page_text and "00073" in page_text
print(json.dumps({"created":str(output),"pages":2,"selected_page":2,"fictional":True,"fields":5,"printed_rows":4,"cells":32}))
