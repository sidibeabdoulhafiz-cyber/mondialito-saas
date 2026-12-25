/**
 * Lecture d'un QR code avec la caméra du téléphone (reprise de Mondialito Sports : scanneurQr). Le lecteur du navigateur
 * s'il existe (Chrome Android), sinon jsQR (iPhone). Rien n'est envoyé : seul le texte lu part au serveur.
 */
const messageCamera = (erreur) => (erreur?.name === 'NotAllowedError'
    ? 'Accès à la caméra refusé. Autorisez la caméra pour ce site (réglages du navigateur), puis réessayez.'
    : 'Impossible d’ouvrir la caméra. Fermez les autres applications qui l’utilisent, puis réessayez.');

async function lecteur() {
    if ('BarcodeDetector' in window) {
        try {
            if ((await window.BarcodeDetector.getSupportedFormats()).includes('qr_code')) {
                const detecteur = new window.BarcodeDetector({ formats: ['qr_code'] });
                return async (video) => (await detecteur.detect(video))[0]?.rawValue ?? null;
            }
        } catch (e) { /* lecteur du navigateur inutilisable : on prend jsQR */ }
    }
    const jsQR = (await import('jsqr')).default;
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    return async (video) => {
        const echelle = Math.min(1, 720 / Math.max(video.videoWidth, video.videoHeight));
        canvas.width = Math.round(video.videoWidth * echelle);
        canvas.height = Math.round(video.videoHeight * echelle);
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        const image = ctx.getImageData(0, 0, canvas.width, canvas.height);
        return jsQR(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' })?.data ?? null;
    };
}

/**
 * Ouvre la caméra arrière et appelle surTexte au premier QR code lu.
 * @returns {Promise<() => void>} fonction qui arrête la caméra
 */
async function ouvrir(video, surTexte) {
    if (!navigator.mediaDevices?.getUserMedia) {
        throw new Error(window.isSecureContext
            ? 'Ce navigateur ne donne pas accès à la caméra. Essayez Safari (iPhone) ou Chrome (Android).'
            : 'La caméra ne fonctionne que sur une adresse sécurisée (https).');
    }
    let flux;
    try {
        flux = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 1280 } }, audio: false });
    } catch (e) {
        throw new Error(messageCamera(e));
    }

    let actif = true, image = 0;
    const arreter = () => {
        actif = false;
        cancelAnimationFrame(image);
        flux.getTracks().forEach((piste) => piste.stop());
        video.srcObject = null;
    };

    try {
        const lire = await lecteur();
        video.srcObject = flux;
        await video.play().catch(() => {});
        const boucle = async () => {
            if (!actif) return;
            if (video.readyState >= 2 && video.videoWidth) {
                const texte = await lire(video).catch(() => null);
                if (!actif) return;
                if (texte) {
                    navigator.vibrate?.(120);
                    surTexte(texte);
                    return;
                }
            }
            image = requestAnimationFrame(boucle);
        };
        boucle();
    } catch (e) {
        arreter();
        throw new Error('Lecture impossible sur cet appareil : tapez le numéro du billet.');
    }

    return arreter;
}

window.msScanneur = { ouvrir };
