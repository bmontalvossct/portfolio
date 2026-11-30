import manifest from '../../data/optimized-logos.json';

// Keep large originals for galleries; small marks only need a crisp 2x variant.
export function optimizedLogo(src, displayWidth = 56, displayHeight = displayWidth) {
    const variants = manifest[src]?.variants;
    const variant = variants?.find((image) => image.width >= displayWidth * 2) || variants?.at(-1);
    return variant || { src, width: displayWidth, height: displayHeight };
}
