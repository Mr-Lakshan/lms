// QR code for setting up two-factor sign-in (Phase 14.1). Only loaded on the 2FA setup page.
import QRCode from 'qrcode';

document.querySelectorAll('[data-qr]').forEach((el) => {
    QRCode.toString(el.dataset.qr, { type: 'svg', margin: 1, width: 200, errorCorrectionLevel: 'M' })
        .then((svg) => { el.innerHTML = svg; })
        .catch(() => { el.textContent = 'QR code could not be drawn. Use the setup key below.'; });
});
