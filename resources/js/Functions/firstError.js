// The server sends every message of a field as a list.
export function firstError(messages) {
    return [messages].flat()[0];
}
