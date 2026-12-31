<template>
  <div>
    <p class="text-sm font-medium text-content">
      {{ trans('web::access_control.eligibility.label') }}
    </p>
    <p class="text-sm text-content-muted">
      {{ trans('web::access_control.eligibility.help') }}
    </p>

    <ToggleField
      v-model="anyone"
      class="mt-3"
      :label="trans('web::access_control.eligibility.everyone')"
      :help="trans('web::access_control.eligibility.everyone_help')"
    />

    <div
      v-show="! anyone"
      class="mt-4"
    >
      <EsiMultiselect
        v-model="model"
        :categories="['corporation', 'alliance']"
        :label="trans('web::access_control.eligibility.label')"
        :show-label="false"
        :placeholder="trans('web::access_control.eligibility.label')"
      />
    </div>
  </div>
</template>

<script setup>
import EsiMultiselect from "@/Shared/Components/EsiMultiselect.vue";
import ToggleField from "./ToggleField.vue";
import { useTranslations } from "@/composables/useTranslations";

// Array of { id, name, category } — corp/alliance criteria entities.
const model = defineModel({ type: Array, default: () => [] });
// anyone → the Doomheim sentinel criterion (open to all).
const anyone = defineModel("anyone", { type: Boolean, default: false });

const { trans } = useTranslations();
</script>
