<template>
  <div>
    <p class="text-sm text-content-muted">
      {{ trans('web::access_control.applies_to.help') }}
    </p>

    <ToggleField
      v-model="everything"
      class="mt-3"
      :label="trans('web::access_control.applies_to.everything')"
      :help="trans('web::access_control.applies_to.everything_help')"
    />

    <div
      v-show="! everything"
      class="mt-6 space-y-6"
    >
      <div>
        <EsiMultiselect
          v-model="allowed"
          :categories="['character', 'corporation', 'alliance']"
          :label="trans('web::access_control.applies_to.mode.only_these')"
          :placeholder="trans('web::access_control.applies_to.mode.only_these')"
        />
      </div>

      <div class="border-t border-line pt-6">
        <EsiMultiselect
          v-model="inverse"
          :categories="['character', 'corporation', 'alliance']"
          :label="trans('web::access_control.applies_to.mode.everyone_except')"
          :placeholder="trans('web::access_control.applies_to.mode.everyone_except')"
        />
      </div>

      <div class="border-t border-line pt-6">
        <EsiMultiselect
          v-model="excluded"
          :categories="['character', 'corporation', 'alliance']"
          :label="trans('web::access_control.applies_to.exclude')"
          :placeholder="trans('web::access_control.applies_to.exclude')"
        />
        <p class="mt-2 text-sm text-content-muted">
          {{ trans('web::access_control.applies_to.exclude_help') }}
        </p>
      </div>
    </div>
  </div>
</template>

<script setup>
import EsiMultiselect from "@/Shared/Components/EsiMultiselect.vue";
import ToggleField from "./ToggleField.vue";
import { useTranslations } from "@/composables/useTranslations";

// The three affiliation types map straight to the backend `affiliation_type` on submit and are
// independent — a group can grant "only these" AND "everyone except" AND "never" at once.
const allowed = defineModel("allowed", { type: Array, default: () => [] });
const inverse = defineModel("inverse", { type: Array, default: () => [] });
const excluded = defineModel("excluded", { type: Array, default: () => [] });
// everything → a single INVERSE Doomheim affiliation (applies to everyone).
const everything = defineModel("everything", { type: Boolean, default: false });

const { trans } = useTranslations();
</script>
