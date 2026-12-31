<template>
  <nav
    class="flex items-center justify-between"
    aria-label="Pagination"
  >
    <div class="flex-1 flex justify-between gap-3 sm:hidden">
      <component
        :is="link.disabled ? 'span' : Link"
        v-for="link in [previousLink, nextLink]"
        :key="link.label"
        v-bind="stepAttributes(link)"
        class="inline-flex items-center px-4 py-2 border border-line-strong text-sm leading-5 font-medium rounded-md bg-surface-raised transition-colors ease-in-out duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        :class="stepClass(link.disabled)"
      >
        {{ link.text }}
      </component>
    </div>
    <div class="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
      <p class="text-sm leading-5 text-content-muted tabular-nums">
        <template v-if="collection.meta.total">
          Showing
          <span class="font-medium text-content">{{ collection.meta.from }}</span>
          to
          <span class="font-medium text-content">{{ collection.meta.to }}</span>
          of
          <span class="font-medium text-content">{{ collection.meta.total }}</span>
          {{ collection.meta.total === 1 ? 'result' : 'results' }}
        </template>
        <template v-else>
          No results
        </template>
      </p>
      <div class="inline-flex rounded-md shadow-xs">
        <component
          :is="link.disabled ? 'span' : Link"
          v-for="link in [firstLink, previousLink]"
          :key="link.label"
          v-bind="stepAttributes(link)"
          :aria-label="link.label"
          class="relative inline-flex items-center px-2 py-2 border border-line-strong bg-surface-raised first:rounded-l-md not-first:-ml-px transition-colors ease-in-out duration-150 focus-visible:z-10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
          :class="stepClass(link.disabled)"
        >
          <component
            :is="link.icon"
            class="h-5 w-5"
            aria-hidden="true"
          />
        </component>

        <Link
          v-for="page in pages"
          :key="page"
          :href="buildHref(page)"
          :aria-label="`Page ${page}`"
          :aria-current="page === currentPage ? 'page' : undefined"
          class="hidden md:inline-flex -ml-px relative items-center px-4 py-2 border border-line-strong text-sm leading-5 font-medium tabular-nums transition-colors ease-in-out duration-150 focus-visible:z-10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
          :class="page === currentPage ? 'bg-accent-soft text-accent-soft-content' : 'bg-surface-raised text-content-secondary hover:bg-surface-muted'"
        >
          {{ page }}
        </Link>

        <component
          :is="link.disabled ? 'span' : Link"
          v-for="link in [nextLink, lastLink]"
          :key="link.label"
          v-bind="stepAttributes(link)"
          :aria-label="link.label"
          class="relative inline-flex items-center px-2 py-2 border border-line-strong bg-surface-raised -ml-px last:rounded-r-md transition-colors ease-in-out duration-150 focus-visible:z-10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
          :class="stepClass(link.disabled)"
        >
          <component
            :is="link.icon"
            class="h-5 w-5"
            aria-hidden="true"
          />
        </component>
      </div>
    </div>
  </nav>
</template>

<script setup>
import { computed } from "vue";
import { Link } from '@inertiajs/vue3';
import { ChevronDoubleLeftIcon, ChevronDoubleRightIcon, ChevronLeftIcon, ChevronRightIcon } from '@heroicons/vue/20/solid';

const props = defineProps({
    collection: {
        type    : Object,
        required: true
    },
    offset: {
        type: Number,
        default: 5
    }
});

const pages = computed(() => {
    let pages = [];
    let from = props.collection.meta.current_page - Math.floor(props.offset / 2);
    if (from < 1) {
        from = 1;
    }
    let to = from + props.offset - 1;
    if (to > props.collection.meta.last_page) {
        to = props.collection.meta.last_page;
    }
    while (from <= to) {
        pages.push(from);
        from++;
    }
    return pages;
})

const currentPage = computed(() => props.collection.meta.current_page)

const prevDisabled = computed(() => props.collection.meta.current_page <= 1)

const nextDisabled = computed(() => props.collection.meta.current_page >= props.collection.meta.last_page)

const firstLink = computed(() => ({ label: 'First page', icon: ChevronDoubleLeftIcon, page: 1, disabled: prevDisabled.value }))
const previousLink = computed(() => ({ label: 'Previous page', text: 'Previous', icon: ChevronLeftIcon, page: currentPage.value - 1, disabled: prevDisabled.value }))
const nextLink = computed(() => ({ label: 'Next page', text: 'Next', icon: ChevronRightIcon, page: currentPage.value + 1, disabled: nextDisabled.value }))
const lastLink = computed(() => ({ label: 'Last page', icon: ChevronDoubleRightIcon, page: props.collection.meta.last_page, disabled: nextDisabled.value }))

function stepAttributes(link) {
    return link.disabled ? { role: 'link', 'aria-disabled': 'true' } : { href: buildHref(link.page) }
}

function stepClass(disabled) {
    return disabled ? 'text-content-subtle cursor-not-allowed' : 'text-content-secondary hover:bg-surface-muted'
}

function buildHref(page) {
    let uri = window.location.search.substring(1);
    let searchParams = new URLSearchParams(uri);

    searchParams.set("page", page);

    return props.collection.meta.path + '?' + searchParams.toString();
}
</script>
