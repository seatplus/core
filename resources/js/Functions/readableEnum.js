export function readableEnum(value) {
    const text = String(value ?? 'unknown').replaceAll('_', ' ');

    return text.charAt(0).toUpperCase() + text.slice(1);
}
