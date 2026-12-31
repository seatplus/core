<template>
  <Combobox
    v-slot="{ open }"
    :model-value="modelValue"
    :by="isSameOption"
    :multiple="multiple"
    :disabled="disabled"
    as="div"
    :class="$attrs.class"
    :style="$attrs.style"
    @update:model-value="select"
  >
    <FormField v-bind="wrapperProps">
      <!-- Without this label Headless UI names the field after the button with the arrows. -->
      <template #label>
        <ComboboxLabel
          :for="wrapperProps.id"
          :class="hideLabel ? 'sr-only' : 'block text-sm font-medium text-content-secondary'"
        >
          {{ label }}
        </ComboboxLabel>
      </template>
      <!-- Headless UI closes the list on blur: the page would move under the pointer and a click below the list would miss. -->
      <div
        class="relative"
        @blur.capture.stop
        @keydown.capture="onKeydownBefore($event, open)"
        @keydown="onKeydownAfter"
      >
        <ComboboxInput
          ref="input"
          v-expanded="open && hasContent"
          v-bind="omit(fieldAttributes($attrs), ['aria-label'])"
          :type="type"
          autocomplete="off"
          :display-value="() => query"
          class="pr-10"
          :class="fieldClass"
          @change="emit('update:query', $event.target.value)"
          @click="openOnClick && ! open && button?.el.click()"
        />
        <ComboboxButton
          v-if="hasContent"
          ref="button"
          :aria-label="buttonLabel"
          class="absolute inset-y-0 right-0 flex cursor-pointer items-center px-2 text-content-subtle hover:text-content-muted disabled:cursor-not-allowed"
        >
          <ChevronUpDownIcon
            class="h-5 w-5"
            aria-hidden="true"
          />
        </ComboboxButton>
        <div
          v-else-if="state !== 'normal'"
          class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3"
        >
          <ExclamationCircleIcon
            class="h-5 w-5"
            :class="state === 'error' ? 'text-danger-icon' : 'text-warning-icon'"
            aria-hidden="true"
          />
        </div>
      </div>

      <!-- A list in the page goes at once, because it moves what is below it. -->
      <Transition
        v-bind="floating ? {} : { css: false, onLeave: leaveAfterTap }"
        leave-active-class="pointer-events-none transition ease-in duration-100"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
        @after-leave="emit('closed')"
      >
        <div
          v-if="open && hasContent"
          class="mt-1 max-h-60 w-full overflow-auto rounded-md bg-surface-overlay py-1 text-left text-base shadow-lg ring-1 ring-line sm:text-sm"
          :class="floating ? 'absolute z-20' : 'relative z-10'"
          @mousedown.prevent
        >
          <div
            v-if="loadingText"
            role="status"
          >
            <div class="flex items-center gap-2 px-3 py-2 text-xs font-medium text-content-muted">
              <span class="h-2 w-2 animate-pulse rounded-full bg-accent-solid" />
              {{ loadingText }}
            </div>
            <div
              v-for="n in 3"
              :key="n"
              class="flex items-center gap-3 px-3 py-2"
            >
              <div class="h-5 w-5 animate-pulse rounded-full bg-surface-strong" />
              <div class="h-3 w-2/3 animate-pulse rounded bg-surface-strong" />
            </div>
          </div>

          <ComboboxOptions
            v-else-if="options.length"
            as="div"
          >
            <div
              v-for="(group, index) in groups"
              :key="group.label"
              :role="group.label ? 'group' : 'none'"
              :aria-labelledby="group.label ? `${wrapperProps.id}-group-${index}` : undefined"
            >
              <div
                v-if="group.label"
                :id="`${wrapperProps.id}-group-${index}`"
                role="presentation"
                class="bg-surface-muted px-3 py-1 text-xs font-semibold uppercase tracking-wide text-content-muted"
              >
                {{ group.label }}
              </div>
              <ComboboxOption
                v-for="option in group.options"
                :key="optionKey(option)"
                v-slot="{ active, selected }"
                :value="option"
                as="template"
              >
                <div
                  class="flex cursor-default items-center gap-3 px-3 py-2 select-none"
                  :class="active ? 'bg-accent-solid text-solid-content' : 'text-content'"
                >
                  <div
                    class="min-w-0 flex-1 truncate"
                    :class="{ 'font-semibold': selected }"
                  >
                    <slot
                      name="option"
                      :option="option"
                      :active="active"
                      :selected="selected"
                    >
                      {{ option.name }}
                    </slot>
                  </div>
                  <CheckIcon
                    v-if="selected"
                    class="h-5 w-5 shrink-0"
                    :class="active ? 'text-solid-content' : 'text-accent'"
                    aria-hidden="true"
                  />
                </div>
              </ComboboxOption>
            </div>
          </ComboboxOptions>

          <p
            v-else
            role="status"
            class="px-3 py-2 text-sm text-content-muted"
          >
            {{ emptyText }}
          </p>
        </div>
      </Transition>

      <template
        v-if="$slots.description"
        #description
      >
        <slot name="description" />
      </template>
    </FormField>
  </Combobox>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { groupBy, omit, once } from 'lodash';
import { Combobox, ComboboxButton, ComboboxInput, ComboboxLabel, ComboboxOption, ComboboxOptions } from '@headlessui/vue';
import { CheckIcon, ChevronUpDownIcon, ExclamationCircleIcon } from '@heroicons/vue/20/solid';
import FormField from '@/Shared/Layout/Forms/FormField.vue';
import { formFieldProps, useFormField } from '@/composables/useFormField';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    ...formFieldProps,
    // The chosen option, or a list of them with `multiple`.
    modelValue: {
        type: [Object, Array],
        default: null,
    },
    query: {
        type: String,
        required: true,
    },
    options: {
        type: Array,
        required: true,
    },
    optionKey: {
        type: Function,
        default: option => option.id,
    },
    // Returns the heading of the group that an option belongs to.
    groupLabel: {
        type: Function,
        default: () => '',
    },
    multiple: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    // Replaces the options while it is set.
    loadingText: {
        type: String,
        default: '',
    },
    // Without this text the list stays hidden while there are no options.
    emptyText: {
        type: String,
        default: '',
    },
    // Lays the list over the content below. Leave it off where a container would clip the list.
    floating: {
        type: Boolean,
        default: false,
    },
    openOnClick: {
        type: Boolean,
        default: false,
    },
    buttonLabel: {
        type: String,
        default: undefined,
    },
    type: {
        type: String,
        default: 'text',
        validator: type => ['text', 'search'].includes(type),
    },
});

const emit = defineEmits(['update:modelValue', 'update:query', 'closed']);

const input = ref(null);
const button = ref(null);
const isLeaving = ref(false);
const heldKeys = [];
let isMoving = false;
let isEscapingUnseen = false;
let tapEndedAt = -Infinity;

const { state, wrapperProps, fieldAttributes, fieldClass } = useFormField(props);

const hasOptions = computed(() => ! props.loadingText && props.options.length > 0);
const hasContent = computed(() => hasOptions.value || Boolean(props.loadingText || props.emptyText));

const groups = computed(() => Object.entries(groupBy(props.options, option => props.groupLabel(option)))
    .map(([label, options]) => ({ label, options })));

// Headless UI also calls a list open that has nothing to show yet.
const vExpanded = (field, { value }) => field.setAttribute('aria-expanded', String(value));

function isSameOption(option, other) {
    return Boolean(option && other) && props.optionKey(option) === props.optionKey(other);
}

// Headless UI moves the active option a frame later and would lose a key that follows sooner.
function releaseKeysAfterMove(field) {
    requestAnimationFrame(() => setTimeout(() => {
        isMoving = false;

        while (! isMoving && heldKeys.length > 0) {
            field.dispatchEvent(new KeyboardEvent('keydown', { key: heldKeys.shift(), bubbles: true, cancelable: true }));
        }
    }));
}

function onKeydownBefore(event, isOpen) {
    const isArrow = ['ArrowDown', 'ArrowUp'].includes(event.key);

    if (isMoving && (isArrow || event.key === 'Enter')) {
        event.preventDefault();
        event.stopPropagation();
        heldKeys.push(event.key);

        return;
    }

    if (isOpen && isArrow) {
        isMoving = true;
        releaseKeysAfterMove(event.target);
    }

    // Enter would close the list before the answer to a search arrives.
    if (event.key === 'Enter' && isOpen && ! hasOptions.value) {
        event.preventDefault();
    }

    // Headless UI would move the active option and keep the text cursor where it is.
    if (['Home', 'End'].includes(event.key)) {
        event.stopPropagation();
    }

    isLeaving.value = event.key === 'Tab';
    isEscapingUnseen = event.key === 'Escape' && isOpen && ! hasContent.value;
}

function onKeydownAfter(event) {
    isLeaving.value = false;

    if (event.key !== 'Escape' || ! event.defaultPrevented) {
        return;
    }

    event.stopPropagation();

    // Without a visible list the key is meant for the surrounding dialog.
    if (isEscapingUnseen) {
        event.currentTarget.parentElement.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
    }
}

function rememberTap(event) {
    tapEndedAt = event.timeStamp;
}

// A tap closes the list before the browser looks for the target of its click.
function leaveAfterTap(panel, done) {
    if (performance.now() - tapEndedAt > 50) {
        done();

        return;
    }

    const finish = once(() => {
        window.removeEventListener('click', finish, true);
        done();
    });

    window.addEventListener('click', finish, true);
    setTimeout(finish, 300);
}

onMounted(() => document.addEventListener('touchend', rememberTap, true));
onUnmounted(() => document.removeEventListener('touchend', rememberTap, true));

function select(value) {
    // Headless UI also selects the active option with Tab, which nobody asked for.
    if (! isLeaving.value) {
        emit('update:modelValue', value);
    }
}

// Headless UI ignores a new text for a moment after a key was pressed.
watch(() => props.query, (query) => {
    if (input.value.el.value !== query) {
        input.value.el.value = query;
    }
}, { flush: 'post' });
</script>
