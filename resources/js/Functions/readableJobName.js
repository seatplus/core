export function readableJobName(className) {
    return className
        .split('\\')
        .at(-1)
        .replace(/([a-z\d])([A-Z])/g, '$1 $2')
        .replace(/([A-Z])([A-Z][a-z])/g, '$1 $2');
}
