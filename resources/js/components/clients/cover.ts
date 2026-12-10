/**
 * Portada de la ficha con los colores de la marca. Cualquier color se oscurece lo necesario para que el texto blanco
 * (incluso al 75 %) se siga leyendo.
 */
type Rgb = [number, number, number];

/** Luminancia máxima del fondo: deja un contraste de al menos 6:1 con el blanco. */
const MAX_LUMINANCE = 0.12;

function parse(hex: string): Rgb | null {
    const m = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(hex.trim());
    if (!m) return null;
    const full = m[1].length === 3 ? [...m[1]].map((c) => c + c).join('') : m[1];
    return [0, 2, 4].map((i) => parseInt(full.slice(i, i + 2), 16)) as Rgb;
}

function luminance(rgb: Rgb) {
    const [r, g, b] = rgb.map((v) => {
        const s = v / 255;
        return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function darken(rgb: Rgb): Rgb {
    let out = rgb;
    while (luminance(out) > MAX_LUMINANCE) out = out.map((v) => Math.floor(v * 0.92)) as Rgb;
    return out;
}

/** Blancos, negros y grises muy puros: solo se usan si la paleta no tiene otra cosa. */
function isNeutral([r, g, b]: Rgb) {
    return Math.max(r, g, b) - Math.min(r, g, b) < 24;
}

/** `background` CSS para la portada, o null si la marca no tiene colores válidos (queda el degradé navy). */
export function coverBackground(colors: { hex: string }[]): string | null {
    const all = colors.map((c) => parse(c.hex)).filter((c): c is Rgb => c !== null);
    if (all.length === 0) return null;
    const vivid = all.filter((c) => !isNeutral(c));
    const picked = (vivid.length > 0 ? vivid : all).slice(0, 3).map(darken);
    if (picked.length === 1) picked.push(picked[0].map((v) => Math.floor(v * 0.55)) as Rgb);
    return `linear-gradient(135deg, ${picked.map((c) => `rgb(${c.join(' ')})`).join(', ')})`;
}
