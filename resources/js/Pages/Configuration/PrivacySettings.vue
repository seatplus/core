<template>
  <Settings>
    <AppHead :app-title="trans('Privacy')" />
    <form
      class="space-y-5 p-4 sm:p-6"
      @submit.prevent="save"
    >
      <p
        v-if="!operator.name || !operator.contact"
        class="flex gap-3 rounded-md bg-warning-surface px-4 py-3 text-sm text-warning-content"
        data-test="missing-operator"
      >
        <ExclamationTriangleIcon
          class="h-5 w-5 shrink-0 text-warning-icon"
          aria-hidden="true"
        />
        {{ trans('The privacy page does not yet say who runs this instance and how to reach you.') }}
      </p>
      <p class="text-sm text-content-muted">
        {{ trans('Everyone can read the privacy page, also without a login.') }}
        <Link
          :href="privacyUrl"
          class="font-medium text-accent hover:underline"
        >
          {{ trans('Show the privacy page') }}
        </Link>
      </p>
      <TextField
        id="name"
        v-model="form.name"
        :label="trans('Name of the operator')"
        :error="form.errors.name"
      />
      <TextField
        id="contact"
        v-model="form.contact"
        :label="trans('Contact for privacy requests')"
        :help="trans('For example an email address, a Discord name or the address of a form.')"
        :error="form.errors.contact"
      />
      <TextareaField
        id="text"
        v-model="form.text"
        rows="16"
        :label="trans('Additional text')"
        :help="textHelp"
        :error="form.errors.text"
      />
      <div class="text-right">
        <Button
          type="submit"
          variant="primary"
          :disabled="form.processing"
        >
          {{ trans('Save') }}
        </Button>
      </div>
    </form>
  </Settings>
</template>

<script setup>
import { computed } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import { ExclamationTriangleIcon } from "@heroicons/vue/20/solid";
import AppHead from "@/Shared/AppHead.vue";
import Button from "@/Shared/Layout/Button.vue";
import TextareaField from "@/Shared/Layout/Forms/TextareaField.vue";
import TextField from "@/Shared/Layout/Forms/TextField.vue";
import Settings from "@/Pages/Configuration/Settings.vue";
import { show, update } from "@/actions/Seatplus/Web/Http/Controllers/PrivacyController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
    operator: {
        type: Object,
        required: true,
    },
    is_saved: {
        type: Boolean,
        required: true,
    },
});

const privacyUrl = show.url();

const form = useForm({
    name: props.operator.name ?? '',
    contact: props.operator.contact ?? '',
    text: props.operator.text ?? '',
});

const textHelp = computed(() => props.is_saved
    ? trans('Only you know the legal basis, the hosting provider, the storage periods and the responsible authority.')
    : trans('This is a suggestion with the defaults of a new installation. Check it: nobody sees it before you save.'))

function save() {
    form.put(update.url(), { preserveScroll: true });
}
</script>
