"""Fixed synthetic Phase 01 renderer proof; no customer data or network assets."""
from pathlib import Path
import argparse
from playwright.sync_api import sync_playwright

parser = argparse.ArgumentParser()
parser.add_argument("--browser", required=True)
parser.add_argument("--output", required=True)
args = parser.parse_args()
output = Path(args.output).resolve()
if output.suffix.lower() != ".pdf" or output.exists():
    raise SystemExit("Provide a new PDF output path")
html = Path(__file__).with_name("phase01_pdf_sample.html").read_text(encoding="utf-8")
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=args.browser, headless=True,
                                chromium_sandbox=True,
                                args=["--disable-dev-shm-usage", "--disable-gpu"], timeout=15000)
    try:
        page = browser.new_page()
        page.route("**/*", lambda route: route.abort())
        page.set_content(html, timeout=10000)
        page.evaluate("document.fonts.ready")
        page.pdf(path=str(output), prefer_css_page_size=True, print_background=True)
    finally:
        browser.close()
print("PDF_RENDER_PASS:", output)
