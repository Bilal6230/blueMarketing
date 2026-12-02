"""Local renderer for sanitized correspondence HTML. No external requests."""
import argparse
import sys
from pathlib import Path
from playwright.sync_api import sync_playwright
p=argparse.ArgumentParser()
p.add_argument("--browser",required=True)
p.add_argument("--input",required=True)
p.add_argument("--output",required=True)
a=p.parse_args()
src=Path(a.input)
dst=Path(a.output)
if src.stat().st_size>12000000 or dst.exists():
    raise SystemExit("Invalid render input/output")
with sync_playwright() as pw:
    try:
        browser=pw.chromium.launch(executable_path=a.browser,headless=True,chromium_sandbox=True,timeout=30000)
    except Exception:
        print("PDF_STAGE_LAUNCH",file=sys.stderr)
        raise
    try:
        page=browser.new_page(java_script_enabled=False)
        page.route("**/*",lambda route: route.abort())
        page.set_content(src.read_text(encoding="utf-8"),timeout=20000)
        page.evaluate("document.fonts.ready")
        page.pdf(path=str(dst),prefer_css_page_size=True,print_background=True)
    except Exception:
        print("PDF_STAGE_RENDER",file=sys.stderr)
        raise
    finally:
        browser.close()
