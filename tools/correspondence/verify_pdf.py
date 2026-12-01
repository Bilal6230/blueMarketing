"""Check the actual synthetic bulk PDF (not an official issued document)."""
import argparse
from pypdf import PdfReader
p=argparse.ArgumentParser()
p.add_argument("pdf")
p.add_argument("--pages",type=int,required=True)
p.add_argument("--width",type=float,default=210)
p.add_argument("--height",type=float,default=297)
a=p.parse_args()
reader=PdfReader(a.pdf)
if len(reader.pages)!=a.pages:
    raise SystemExit(f"FAIL: expected {a.pages} pages, found {len(reader.pages)}")
print("PASS page count:",len(reader.pages))
for i,page in enumerate(reader.pages,1):
    w=float(page.mediabox.width)*25.4/72
    h=float(page.mediabox.height)*25.4/72
    if abs(w-a.width)>1 or abs(h-a.height)>1:
        raise SystemExit(f"FAIL page {i} paper size: {w:.2f} x {h:.2f} mm")
print("PASS paper dimensions")
names=set()
embedded=set()
for page in reader.pages:
    res=page.get("/Resources")
    if not res: continue
    fonts=res.get_object().get("/Font")
    if not fonts: continue
    for ref in fonts.get_object().values():
        font=ref.get_object()
        name=str(font.get("/BaseFont",""))
        names.add(name)
        descendants=font.get("/DescendantFonts") or [font]
        for child in descendants:
            desc=child.get_object().get("/FontDescriptor")
            if desc and any(k in desc.get_object() for k in ("/FontFile","/FontFile2","/FontFile3")):
                embedded.add(name)
print("Fonts:",", ".join(sorted(names)))
print("Embedded:",", ".join(sorted(embedded)))
if not any("nastal" in n.lower() or "nastale" in n.lower() for n in embedded):
    raise SystemExit("FAIL no embedded Nastaleeq font; install permitted Urdu font and retest")
print("PASS Nastaleeq font embedded")
print("Visual Urdu shaping and actual printed margins still need browser/printer inspection.")
