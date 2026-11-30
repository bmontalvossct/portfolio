import manifest from '../../data/optimized-logos.json';

// Keep large originals for galleries; small marks only need a crisp 2x variant.
export function optimizedLogo(src, displayWidth = 56, displayHeight = displayWidth) {
    const variants = manifest[src]?.variants.filter((image) => !image.projectOnly);
    const variant = variants?.find((image) => image.width >= displayWidth * 2) || variants?.at(-1);
    return variant || { src, width: displayWidth, height: displayHeight };
}

export function optimizedProjectLogo(src) {
    const variants = manifest[src]?.variants.filter((image) => image.projectOnly);
    if (!variants?.length) return optimizedLogo(src, 56);
    const image = variants.at(-1);
    return {
        src: image.src,
        width: image.width,
        height: image.height,
        srcset: variants.map((image) => `${image.src} ${image.width}w`).join(', '),
        sizes: '42px',
    };
}
