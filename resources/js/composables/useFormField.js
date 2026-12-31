import { omit } from 'lodash';
import { computed, useId } from 'vue';
import { firstError } from '@/Functions/firstError';

export const formFieldProps = {
    label: {
        type: String,
        required: true,
    },
    hideLabel: {
        type: Boolean,
        default: false,
    },
    id: {
        type: String,
        default: undefined,
    },
    help: {
        type: String,
        default: '',
    },
    error: {
        type: [String, Array],
        default: '',
    },
    warning: {
        type: String,
        default: '',
    },
};

/** Connects a native field with the label, the help and the message that FormField shows. */
export function useFormField(props) {
    const generatedId = useId();
    const id = computed(() => props.id ?? generatedId);
    const error = computed(() => firstError(props.error) ?? '');
    const message = computed(() => [error.value, props.warning].filter(Boolean).join(' '));

    const state = computed(() => {
        if (error.value) {
            return 'error';
        }

        return props.warning ? 'warning' : 'normal';
    });

    const wrapperProps = computed(() => ({
        id: id.value,
        label: props.label,
        hideLabel: props.hideLabel,
        help: props.help,
        message: message.value,
        state: state.value,
    }));

    function fieldAttributes(attributes) {
        const describedBy = [
            attributes['aria-describedby'],
            props.help && `${id.value}-help`,
            message.value && `${id.value}-${state.value}`,
        ].filter(Boolean).join(' ');

        return {
            ...omit(attributes, ['class', 'style']),
            id: id.value,
            'aria-label': props.hideLabel ? props.label : undefined,
            'aria-invalid': error.value ? true : undefined,
            'aria-describedby': describedBy || undefined,
        };
    }

    const stateClasses = {
        normal: 'border-line-strong focus:border-focus focus:ring-focus',
        warning: 'border-warning-line focus:border-warning-icon focus:ring-warning-icon',
        error: 'border-danger-line focus:border-danger-solid focus:ring-danger-solid',
    };

    // A smaller font would make iOS zoom into the field.
    const fieldClass = computed(() => `block w-full rounded-md text-base shadow-xs sm:text-sm disabled:cursor-not-allowed disabled:opacity-50 ${stateClasses[state.value]}`);

    return { state, wrapperProps, fieldAttributes, fieldClass };
}
