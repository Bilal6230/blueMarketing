import sys
import qrcode
from qrcode.constants import ERROR_CORRECT_M
if len(sys.argv)!=3 or len(sys.argv[1])>500:
    raise SystemExit("Invalid QR input")
qr=qrcode.QRCode(error_correction=ERROR_CORRECT_M,box_size=8,border=4)
qr.add_data(sys.argv[1])
qr.make(fit=True)
qr.make_image(fill_color="black",back_color="white").save(sys.argv[2])
