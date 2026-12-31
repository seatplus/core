import { nextTick, onBeforeUnmount, toValue, watch } from 'vue';

/** Headless UI loses the focus of a dialog that closes with a transition. Call the result after the transition. */
export function useReturnFocus(isOpen) {
    let opener = null;

    async function returnFocus() {
        const element = opener;
        opener = null;

        await nextTick();

        // The user may already have moved on while the dialog was fading out.
        if (element?.isConnected && document.activeElement === document.body) {
            element.focus({ preventScroll: true });
        }
    }

    watch(() => toValue(isOpen), (open) => {
        if (open) {
            opener = document.activeElement;
        }
    }, { immediate: true });

    onBeforeUnmount(returnFocus);

    return returnFocus;
}
