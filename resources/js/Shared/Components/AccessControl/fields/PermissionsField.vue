<template>
  <div>
    <p class="text-sm text-content-muted">
      {{ trans('web::access_control.permissions.help') }}
    </p>
    <input
      v-model="query"
      type="text"
      :placeholder="trans('web::access_control.permissions.search')"
      :aria-label="trans('web::access_control.permissions.search')"
      class="mt-2 block w-full rounded-md border-line-strong text-sm shadow-xs focus:border-focus focus:ring-focus"
    >
    <div class="mt-2 max-h-64 divide-y divide-line overflow-auto rounded-md border border-line">
      <label
        v-for="permission in filtered"
        :key="permission"
        class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-surface-muted"
      >
        <input
          v-model="model"
          type="checkbox"
          :value="permission"
          class="rounded border-line-strong bg-surface-raised text-accent-solid checked:border-transparent checked:bg-accent-solid focus:ring-focus focus:ring-offset-surface-raised"
        >
        <span class="min-w-0 text-content-secondary wrap-break-word">{{ permission }}</span>
      </label>
      <p
        v-if="! filtered.length"
        class="px-3 py-2 text-sm text-content-muted"
      >
        {{ trans('web::access_control.permissions.none') }}
      </p>
    </div>
    <p class="mt-1 text-xs text-content-muted tabular-nums">
      {{ trans('web::access_control.permissions.selected', { count: model.length }) }}
    </p>
  </div>
</template>

<script setup>
import { computed, ref } from "vue";
import { useTranslations } from "@/composables/useTranslations";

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
