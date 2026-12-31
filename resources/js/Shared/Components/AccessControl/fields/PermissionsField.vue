<template>
  <div>
    <p class="text-sm text-content-muted">
      {{ trans('web::access_control.permissions.help') }}
    </p>
    <TextField
      v-model="query"
      :label="trans('web::access_control.permissions.search')"
      hide-label
      :placeholder="trans('web::access_control.permissions.search')"
      class="mt-2"
    />
    <div class="mt-2 max-h-64 divide-y divide-line overflow-auto rounded-md border border-line">
      <ChoiceField
        v-for="permission in filtered"
        :key="permission"
        v-model="model"
        type="checkbox"
        :value="permission"
        :label="permission"
        class="px-3 py-2 hover:bg-surface-muted"
      />
      <EmptyState
        v-if="! filtered.length"
        :title="trans('web::access_control.permissions.none')"
      />
    </div>
    <p class="mt-1 text-xs text-content-muted tabular-nums">
      {{ trans('web::access_control.permissions.selected', { count: model.length }) }}
    </p>
  </div>
</template>

<script setup>
import { computed, ref } from "vue";
import { useTranslations } from "@/composables/useTranslations";
import ChoiceField from "@/Shared/Layout/Forms/ChoiceField.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import TextField from "@/Shared/Layout/Forms/TextField.vue";

// Array of permission name strings the group grants.
const model = defineModel({ type: Array, default: () => [] });

const props = defineProps({
    availablePermissions: { type: Array, default: () => [] },
});

const { trans } = useTranslations();

const query = ref("");
const filtered = computed(() => {
    const needle = query.value.trim().toLowerCase();

    return needle
        ? props.availablePermissions.filter((permission) => permission.toLowerCase().includes(needle))
        : props.availablePermissions;
});
</script>
