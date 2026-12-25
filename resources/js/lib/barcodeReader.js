// قراءة باركود Code 128 من الكاميرا أو من صورة (مكتبة ZXing، تُحمَّل عند أول استعمال فقط).

let loading = null;

async function reader() {
    loading ??= Promise.all([import('@zxing/browser'), import('@zxing/library')]).then(([browser, library]) => {
        const hints = new Map([
            [library.DecodeHintType.POSSIBLE_FORMATS, [library.BarcodeFormat.CODE_128]],
            [library.DecodeHintType.TRY_HARDER, true],
        ]);
        return new browser.BrowserMultiFormatOneDReader(hints);
    });
    return loading;
}

function draw(image, size, turned) {
    const scale = Math.min(1, size / Math.max(image.width, image.height));
    const width = Math.round(image.width * scale);
    const height = Math.round(image.height * scale);
    const canvas = document.createElement('canvas');
    canvas.width = turned ? height : width;
    canvas.height = turned ? width : height;
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    if (turned) {
        context.translate(height, 0);
        context.rotate(Math.PI / 2);
    }
    context.drawImage(image, 0, 0, width, height);
    return canvas;
}

/** رمز الباركود في الصورة، أو null. تُجرَّب عدة أحجام، ومع تدوير ربع دورة. */
export async function readFromImage(file) {
    const zxing = await reader();
    const image = await createImageBitmap(file);
    try {
        for (const size of [1600, 1000, 640]) {
            for (const turned of [false, true]) {
                try {
                    return zxing.decodeFromCanvas(draw(image, size, turned)).getText();
                } catch {
                    // لا باركود بهذا الحجم أو الاتجاه
                }
            }
        }
        return null;
    } finally {
        image.close();
    }
}

/** يقرأ من الكاميرا الخلفية حتى أول باركود. يعيد دالة إيقاف. */
export async function readFromCamera(video, onCode) {
    const zxing = await reader();
    const controls = await zxing.decodeFromConstraints({ video: { facingMode: 'environment' } }, video, (result, error, active) => {
        if (!result) return;
        active.stop();
        onCode(result.getText());
    });
    return () => controls.stop();
}
