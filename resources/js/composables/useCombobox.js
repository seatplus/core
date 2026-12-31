import { onClickOutside } from '@vueuse/core';
import { computed, nextTick, ref, toValue, useId, watch } from 'vue';

// Headless UI moves the active option a frame later, so a quick Enter after an arrow key would select nothing.
export function useCombobox({ root, options, onSelect, canOpen = () => true }) {
    const listId = useId();
    const isOpen = ref(false);
    const activeIndex = ref(0);

    const hasList = computed(() => isOpen.value && toValue(options).length > 0);

    const optionId = (index) => `${listId}-${index}`;

    const inputAttributes = computed(() => ({
        role: 'combobox',
        autocomplete: 'off',
        'aria-autocomplete': 'list',
        'aria-expanded': hasList.value,
        'aria-controls': hasList.value ? listId : undefined,
        'aria-activedescendant': hasList.value ? optionId(activeIndex.value) : undefined,
    }));

    function open() {
        if (! canOpen()) {
            return;
        }

        isOpen.value = true;
        activeIndex.value = 0;
    }

    function close() {
        isOpen.value = false;
    }

    function toggle() {
        isOpen.value ? close() : open();
    }

    function select(option) {
        close();
        onSelect(option);
    }

    async function moveActive(step) {
        if (! isOpen.value) {
            open();
            return;
        }

        activeIndex.value = Math.max(0, Math.min(activeIndex.value + step, toValue(options).length - 1));
        await nextTick();
        document.getElementById(optionId(activeIndex.value))?.scrollIntoView({ block: 'nearest' });
    }

    function onKeydown(event) {
        if (event.isComposing) {
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            moveActive(event.key === 'ArrowDown' ? 1 : -1);
            return;
        }

        if (! isOpen.value) {
            return;
        }

        if (event.key === 'Tab') {
            close();
            return;
        }

        if (event.key === 'Escape') {
            // A dialog around the list stays open, because it ignores a handled Escape.
            event.preventDefault();
            close();
            return;
        }

        const option = toValue(options)[activeIndex.value];

        if (event.key === 'Enter' && option) {
            event.preventDefault();
            select(option);
        }
    }

    watch(() => toValue(options), () => { activeIndex.value = 0; });

    // On blur the content below would move up before the mouse button is released, and the click would be lost.
    onClickOutside(root, close);

    return { listId, isOpen, hasList, activeIndex, optionId, inputAttributes, open, close, toggle, select, onKeydown };
}
