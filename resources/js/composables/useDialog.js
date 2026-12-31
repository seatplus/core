import { FocusTrap } from '@headlessui/vue';
import { useEventListener } from '@vueuse/core';
import { nextTick, onBeforeUnmount, toValue, watch } from 'vue';

// The focus lock would keep Tab from reaching the guards that wrap the focus around.
export const trapFeatures = FocusTrap.features.InitialFocus | FocusTrap.features.TabLock;

/** Closes a dialog with Escape and returns the focus to the element that opened it. */
export function useDialog(isOpen, close) {
    let opener = null;

    async function restoreFocus() {
        const element = opener;
        opener = null;

        // The focus trap would pull the focus back until it is unmounted.
        await nextTick();

        if (element?.isConnected) {
            element.focus({ preventScroll: true });
        }
    }

    watch(() => toValue(isOpen), (open, wasOpen) => {
        if (open) {
            opener = document.activeElement;
        } else if (wasOpen) {
            restoreFocus();
        }
    }, { immediate: true });

    onBeforeUnmount(() => {
        if (toValue(isOpen)) {
            restoreFocus();
        }
    });

    useEventListener(window, 'keydown', (event) => {
        // An open dropdown in the dialog handles Escape itself.
        if (event.key !== 'Escape' || event.defaultPrevented || event.isComposing || ! toValue(isOpen)) {
            return;
        }

        event.preventDefault();
        close();
    });
}
