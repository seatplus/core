<template>
  <div class="space-y-6">
    <div class="rounded-lg bg-surface-raised p-4 shadow-sm dark:ring-1 dark:ring-line sm:p-6">
      <NameField
        v-model="form.name"
        :error="form.errors.name"
      />
    </div>

    <div class="rounded-lg bg-surface-raised p-4 shadow-sm dark:ring-1 dark:ring-line sm:p-6">
      <h2 class="text-base font-semibold text-content">
        {{ trans('web::access_control.sections.membership') }}
      </h2>
      <div class="mt-4">
        <JoinMethodField
          v-model="form.method"
          :join-methods="joinMethods"
        />
      </div>
      <div
        v-if="selectedMethod?.uses_eligibility"
        class="mt-6 border-t border-line pt-6"
      >
        <EligibilityField
          v-model="form.eligibility"
          v-model:anyone="form.anyone"
        />
      </div>
    </div>

    <div class="rounded-lg bg-surface-raised p-4 shadow-sm dark:ring-1 dark:ring-line sm:p-6">
      <h2 class="text-base font-semibold text-content">
        {{ trans('web::access_control.sections.authorization') }}
      </h2>
      <div class="mt-4">
        <AppliesToField
          v-model:allowed="form.allowed"
          v-model:inverse="form.inverse"
          v-model:excluded="form.excluded"
          v-model:everything="form.everything"
        />
      </div>
    </div>

    <div class="rounded-lg bg-surface-raised p-4 shadow-sm dark:ring-1 dark:ring-line sm:p-6">
      <h2 class="text-base font-semibold text-content">
        {{ trans('web::access_control.sections.permissions') }}
      </h2>
      <div class="mt-4">
        <PermissionsField
          v-model="form.permissions"
          :available-permissions="availablePermissions"
        />
      </div>
    </div>

    <div class="flex flex-col items-end gap-3">
      <OtherFormErrors :errors="form.errors" />
      <Button
        variant="primary"
        :is-inertia-button="false"
        :disabled="form.processing"
        @click="save"
      >
        {{ trans('web::access_control.actions.save') }}
      </Button>
    </div>
  </div>
</template>

<script setup>
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import Button from "@/Shared/Layout/Button.vue";
import OtherFormErrors from "./OtherFormErrors.vue";
import NameField from "./fields/NameField.vue";
import JoinMethodField from "./fields/JoinMethodField.vue";
import EligibilityField from "./fields/EligibilityField.vue";
import AppliesToField from "./fields/AppliesToField.vue";
import PermissionsField from "./fields/PermissionsField.vue";
import { useTranslations } from "@/composables/useTranslations";
import { buildRolePayload, entitiesToSelections } from "@/composables/useRolePayload";
import { automatic, manual, onRequest, optIn } from "@/routes/acl/update";

const props = defineProps({
    role: { type: Object, required: true },
    joinMethods: { type: Array, default: () => [] },
    availablePermissions: { type: Array, default: () => [] },
});

const { trans } = useTranslations();

const form = useForm({
    name: props.role.name,
    method: props.role.type,
    allowed: entitiesToSelections(props.role.applies_to?.allowed),
    inverse: entitiesToSelections(props.role.applies_to?.inverse),
    excluded: entitiesToSelections(props.role.applies_to?.excluded),
    everything: props.role.applies_to?.everything ?? false,
    eligibility: entitiesToSelections(props.role.eligibility?.entities),
    anyone: props.role.eligibility?.anyone ?? false,
    permissions: [...(props.role.permissions ?? [])],
});

const selectedMethod = computed(() => props.joinMethods.find((method) => method.key === form.method));

const updateActions = { automatic, manual, "on-request": onRequest, "opt-in": optIn };

const save = () => {
    form
        .transform((data) => buildRolePayload(data, selectedMethod.value))
        .post(updateActions[form.method].url({ role_id: props.role.id }), { preserveScroll: true, onError: focusNameError });
};

const focusNameError = (errors) => {
    if (errors.name) {
        document.getElementById("role-name")?.focus();
    }
};
</script>
