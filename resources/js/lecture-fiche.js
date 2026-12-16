/**
 * Lecture de la photo d'une fiche de match à cocher (FicheCocheePdf), dans le navigateur, sans IA :
 *  1. les 4 repères noirs des coins sont retrouvés (taches carrées pleines) ;
 *  2. le QR code donne le code de l'impression et le sens de la feuille (il est en haut à droite) ;
 *  3. une homographie redresse la feuille (photo de travers, en perspective) ;
 *  4. chaque case est mesurée : part de pixels foncés à l'intérieur, comparée au papier autour.
 * Rien n'est envoyé à un service extérieur : seul le résultat (cases cochées) part au serveur.
 */

const SEUIL_COCHE = 0.11;   // part de l'intérieur de la case couverte par le trait (une croix au stylo ≈ 0,2 à 0,5)

async function chargerImage(fichier, max = 2200) {
    const bmp = await createImageBitmap(fichier, { imageOrientation: 'from-image' });
    const k = Math.min(1, max / Math.max(bmp.width, bmp.height));
    const c = document.createElement('canvas');
    c.width = Math.round(bmp.width * k);
    c.height = Math.round(bmp.height * k);
    const ctx = c.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(bmp, 0, 0, c.width, c.height);
    bmp.close?.();
    return { canvas: c, ctx, data: ctx.getImageData(0, 0, c.width, c.height) };
}

function niveauxDeGris({ data, width, height }) {
    const g = new Uint8ClampedArray(width * height);
    for (let i = 0, p = 0; i < g.length; i++, p += 4) g[i] = (data[p] * 299 + data[p + 1] * 587 + data[p + 2] * 114) / 1000;
    return g;
}

/** Image intégrale : moyenne locale en temps constant (seuil adaptatif, insensible aux ombres). */
function integrale(g, w, h) {
    const s = new Float64Array((w + 1) * (h + 1));
    for (let y = 1; y <= h; y++) {
        let ligne = 0;
        for (let x = 1; x <= w; x++) {
            ligne += g[(y - 1) * w + (x - 1)];
            s[y * (w + 1) + x] = s[(y - 1) * (w + 1) + x] + ligne;
        }
    }
    return (x0, y0, x1, y1) => {
        x0 = Math.max(0, x0); y0 = Math.max(0, y0); x1 = Math.min(w, x1); y1 = Math.min(h, y1);
        const n = (x1 - x0) * (y1 - y0) || 1;
        return (s[y1 * (w + 1) + x1] - s[y0 * (w + 1) + x1] - s[y1 * (w + 1) + x0] + s[y0 * (w + 1) + x0]) / n;
    };
}

/** Taches foncées (composantes connexes) : candidats repères = carrés pleins. */
function reperes(g, w, h, moyenne) {
    const r = Math.round(Math.min(w, h) / 8);
    const fonce = new Uint8Array(w * h);
    for (let y = 0; y < h; y += 1) {
        for (let x = 0; x < w; x += 1) {
            const i = y * w + x;
            fonce[i] = g[i] < Math.min(110, moyenne(x - r, y - r, x + r, y + r) * 0.6) ? 1 : 0;
        }
    }
    const etiquette = new Int32Array(w * h);
    const pile = new Int32Array(w * h);
    const candidats = [];
    let n = 0;
    const minA = (Math.min(w, h) * 0.012) ** 2, maxA = (Math.min(w, h) * 0.09) ** 2;
    for (let i = 0; i < fonce.length; i++) {
        if (!fonce[i] || etiquette[i]) continue;
        n++;
        let haut = 0, aire = 0, sx = 0, sy = 0, x0 = w, y0 = h, x1 = 0, y1 = 0;
        pile[haut++] = i;
        etiquette[i] = n;
        while (haut) {
            const p = pile[--haut];
            const px = p % w, py = (p - px) / w;
            aire++; sx += px; sy += py;
            if (px < x0) x0 = px; if (px > x1) x1 = px; if (py < y0) y0 = py; if (py > y1) y1 = py;
            for (const q of [p - 1, p + 1, p - w, p + w]) {
                if (q < 0 || q >= fonce.length || etiquette[q] || !fonce[q]) continue;
                if ((q === p - 1 && px === 0) || (q === p + 1 && px === w - 1)) continue;
                etiquette[q] = n;
                pile[haut++] = q;
            }
        }
        const bw = x1 - x0 + 1, bh = y1 - y0 + 1;
        if (aire < minA || aire > maxA) continue;
        const ratio = bw / bh;
        if (ratio < 0.55 || ratio > 1.8 || aire / (bw * bh) < 0.72) continue;
        candidats.push({ x: sx / aire, y: sy / aire, aire });
    }
    return candidats;
}

/** Résout l'homographie qui envoie src[i] sur dst[i] (4 points). */
function homographie(src, dst) {
    const A = [], b = [];
    for (let i = 0; i < 4; i++) {
        const [x, y] = src[i], [u, v] = dst[i];
        A.push([x, y, 1, 0, 0, 0, -u * x, -u * y]); b.push(u);
        A.push([0, 0, 0, x, y, 1, -v * x, -v * y]); b.push(v);
    }
    // Élimination de Gauss avec pivot partiel
    for (let c = 0; c < 8; c++) {
        let p = c;
        for (let r = c + 1; r < 8; r++) if (Math.abs(A[r][c]) > Math.abs(A[p][c])) p = r;
        [A[c], A[p]] = [A[p], A[c]]; [b[c], b[p]] = [b[p], b[c]];
        for (let r = 0; r < 8; r++) {
            if (r === c) continue;
            const f = A[r][c] / A[c][c];
            for (let k = c; k < 8; k++) A[r][k] -= f * A[c][k];
            b[r] -= f * b[c];
        }
    }
    const m = b.map((v, i) => v / A[i][i]);
    return (x, y) => {
        const d = m[6] * x + m[7] * y + 1;
        return [(m[0] * x + m[1] * y + m[2]) / d, (m[3] * x + m[4] * y + m[5]) / d];
    };
}

/**
 * @param {File} fichier photo de la fiche
 * @param {{w:number,h:number,marqueurs:number[][],cases:{x:number,y:number,s:number}[]}} layout positions sur la feuille
 * @returns {{ok:boolean, erreur?:string, code?:string, valeurs?:number[], apercu?:string}}
 */
export async function lireFiche(fichier, layout, progression = () => {}) {
    progression(5);
    const { canvas, ctx, data } = await chargerImage(fichier);
    const w = data.width, h = data.height;
    const g = niveauxDeGris(data);
    const moyenne = integrale(g, w, h);
    progression(25);

    // QR code : code de l'impression, et coin haut droit de la feuille
    let code = null, qr = null;
    try {
        const jsQR = (await import('jsqr')).default;
        const lu = jsQR(data.data, w, h, { inversionAttempts: 'dontInvert' });
        if (lu && /^MSFICHE:/.test(lu.data)) {
            code = lu.data.slice(8);
            const l = lu.location;
            qr = [(l.topLeftCorner.x + l.bottomRightCorner.x) / 2, (l.topLeftCorner.y + l.bottomRightCorner.y) / 2];
        }
    } catch (e) { /* QR illisible : on continue avec la fiche la plus récente */ }
    progression(45);

    const cands = reperes(g, w, h, moyenne);
    if (cands.length < 4) return { ok: false, erreur: 'Les 4 carrés noirs des coins ne sont pas tous visibles : reprenez la photo avec toute la feuille, bien éclairée.' };
    // Les plus extrêmes dans chaque direction : coins de l'image (haut gauche, haut droite, bas droite, bas gauche)
    const pick = (f) => cands.reduce((a, c) => (f(c) > f(a) ? c : a));
    const coins = [pick((c) => -(c.x + c.y)), pick((c) => c.x - c.y), pick((c) => c.x + c.y), pick((c) => -(c.x - c.y))];
    if (new Set(coins).size < 4) return { ok: false, erreur: 'Feuille mal cadrée : les 4 coins doivent apparaître sur la photo.' };
    // Sens de la feuille : son coin haut droit est le repère le plus proche du QR code (sinon : feuille droite)
    let decal = 1;
    if (qr) {
        const d = coins.map((c) => Math.hypot(c.x - qr[0], c.y - qr[1]));
        decal = d.indexOf(Math.min(...d));
    }
    // Ordre de la feuille (haut gauche, haut droite, bas droite, bas gauche) dans l'ordre des coins de l'image
    const tl = coins[(decal + 3) % 4], tr = coins[decal], br = coins[(decal + 1) % 4], bl = coins[(decal + 2) % 4];
    const M = layout.marqueurs;   // haut gauche, haut droite, bas gauche, bas droite
    const H = homographie([M[0], M[1], M[3], M[2]], [[tl.x, tl.y], [tr.x, tr.y], [br.x, br.y], [bl.x, bl.y]]);
    progression(65);

    // Mesure de chaque case
    const echantillon = (x, y) => {
        const [u, v] = H(x, y);
        const xi = Math.round(u), yi = Math.round(v);
        return xi >= 0 && yi >= 0 && xi < w && yi < h ? g[yi * w + xi] : 255;
    };
    const valeurs = layout.cases.map((c) => {
        // Papier autour de la case (référence de luminosité)
        const ref = [];
        for (let t = 0; t < 8; t++) {
            ref.push(echantillon(c.x - c.s * 0.35, c.y + (c.s * t) / 7));
            ref.push(echantillon(c.x + c.s * 1.35, c.y + (c.s * t) / 7));
        }
        ref.sort((a, b) => a - b);
        const papier = ref[Math.floor(ref.length * 0.7)];
        let fonces = 0, n = 0;
        const marge = 0.24, N = 11;
        for (let a = 0; a < N; a++) {
            for (let b = 0; b < N; b++) {
                const x = c.x + c.s * (marge + ((1 - 2 * marge) * a) / (N - 1));
                const y = c.y + c.s * (marge + ((1 - 2 * marge) * b) / (N - 1));
                if (echantillon(x, y) < papier * 0.62) fonces++;
                n++;
            }
        }
        return Math.round((fonces / n) * 1000) / 1000;
    });
    progression(85);

    // Aperçu : la feuille redressée avec les cases lues entourées (vert = cochée)
    const L = 1100, Hh = Math.round((L * layout.h) / layout.w), k = layout.w / L;
    const ap = document.createElement('canvas');
    ap.width = L; ap.height = Hh;
    const actx = ap.getContext('2d');
    const out = actx.createImageData(L, Hh);
    for (let y = 0; y < Hh; y++) {
        for (let x = 0; x < L; x++) {
            const v = echantillon(x * k, y * k), p = (y * L + x) * 4;
            out.data[p] = out.data[p + 1] = out.data[p + 2] = v; out.data[p + 3] = 255;
        }
    }
    actx.putImageData(out, 0, 0);
    layout.cases.forEach((c, i) => {
        if (valeurs[i] < SEUIL_COCHE) return;
        actx.strokeStyle = '#16a34a'; actx.lineWidth = 2;
        actx.strokeRect(c.x / k - 2, c.y / k - 2, c.s / k + 4, c.s / k + 4);
    });
    progression(100);

    return { ok: true, code, valeurs, seuil: SEUIL_COCHE, apercu: ap.toDataURL('image/jpeg', 0.8), photo: canvas };
}

/** Photo réduite à envoyer pour l'archive (≈ 1600 px, JPEG 75 %). */
export function photoReduite(canvas, max = 1600) {
    const k = Math.min(1, max / Math.max(canvas.width, canvas.height));
    const c = document.createElement('canvas');
    c.width = Math.round(canvas.width * k); c.height = Math.round(canvas.height * k);
    c.getContext('2d').drawImage(canvas, 0, 0, c.width, c.height);
    return new Promise((ok) => c.toBlob(ok, 'image/jpeg', 0.75));
}

// Point d'entrée de la page « Vérifier la fiche » (garde aussi le module dans la construction)
window.msLectureFiche = { lireFiche, photoReduite };
