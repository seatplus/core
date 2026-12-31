<template>
  <ul class="divide-y divide-line">
    <DispatchableEntry
      v-for="(entity, index) in entities"
      :key="index"
      :entry="entity"
    />

    <li
      v-if="http.processing"
      class="px-6 py-4 text-sm text-content-muted"
    >
      {{ trans('Loading…') }}
    </li>

    <li
      v-else-if="entities.length === 0"
    >
      <EmptyState :title="emptyText ?? trans('no entries')" />
    </li>

    <li
      v-if="nextUrl && !http.processing"
      class="px-6 py-3"
    >
      <Button
        variant="link"
        class="w-full"
        @click="load"
      >
        {{ trans('Load more') }}
      </Button>
    </li>
  </ul>
</template>

<script setup>
import Button from "@/Shared/Layout/Button.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import { onMounted, ref } from "vue";
import { useHttp } from "@inertiajs/vue3";
import { getEntities } from "@/actions/Seatplus/Web/Http/Controllers/Queue/DispatchJobController";
import DispatchableEntry from "./DispatchableEntry.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    params: {
        type: Object,
        required: true,
    },
    emptyText: {
        type: String,
        default: undefined,
    },
});

const http = useHttp({});
const entities = ref([]);
const nextUrl = ref(getEntities.url());

// The endpoint returns a Laravel paginator; `links.next` carries the page cursor as
// a query string, so the same body params fetch each subsequent page.
const load = async () => {
    if (http.processing || nextUrl.value == null) {
        return;
    }

    try {
        const page = await http.transform(() => props.params).post(nextUrl.value);

        entities.value.push(...page.data);
        nextUrl.value = page.links?.next ?? null;
    } catch (error) {
        console.error(error);
    }
};

onMounted(load);
</script>
