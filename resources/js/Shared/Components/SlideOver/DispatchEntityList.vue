<template>
  <ul class="divide-y divide-line">
    <DispatchableEntry
      v-for="(entity, index) in entities"
      :key="`${label} ${index}`"
      :entry="entity"
    />

    <li
      v-if="http.processing"
      class="px-6 py-4 text-center text-sm text-content-muted"
    >
      Loading…
    </li>

    <li
      v-else-if="entities.length === 0"
      class="px-6 py-4 text-center text-sm text-content-muted"
    >
      {{ emptyText }}
    </li>

    <li
      v-if="nextUrl && !http.processing"
      class="px-6 py-3"
    >
      <button
        type="button"
        class="w-full cursor-pointer rounded-md text-center text-sm font-medium text-accent hover:text-accent-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        @click="load"
      >
        Load more
      </button>
    </li>
  </ul>
</template>

<script setup>
import { onMounted, ref } from "vue";
import { useHttp } from "@inertiajs/vue3";
import { getEntities } from "@/actions/Seatplus/Web/Http/Controllers/Queue/DispatchJobController";
import DispatchableEntry from "./DispatchableEntry.vue";

const props = defineProps({
    params: {
        type: Object,
        required: true,
    },
    label: {
        type: String,
        default: "entry",
    },
    emptyText: {
        type: String,
        default: "no entries",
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
