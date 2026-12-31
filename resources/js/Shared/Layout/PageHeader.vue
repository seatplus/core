<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { ChevronLeftIcon, ChevronRightIcon } from '@heroicons/vue/20/solid';
import { last } from "lodash";
import AppHead from "@/Shared/AppHead.vue";
import { useTranslations } from "@/composables/useTranslations";

const props = defineProps({
    breadcrumbs: {
        type: Array,
        default: () => []
    },
    pageTitle: {
        type: String,
        default: ''
    }
})

const { trans } = useTranslations()

const getBack = computed(() => {
    return last(props.breadcrumbs)
})

</script>

<template>
  <AppHead
    v-if="pageTitle"
    :app-title="pageTitle"
  />

  <div>
    <div v-if="breadcrumbs.length > 0">
      <nav
        class="sm:hidden"
        :aria-label="trans('Breadcrumb')"
      >
        <Link
          :href="getBack.route"
          class="flex items-center text-sm leading-5 font-medium text-content-muted hover:text-content-secondary rounded-sm transition duration-150 ease-in-out focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        >
          <ChevronLeftIcon
            class="shrink-0 -ml-1 mr-1 h-5 w-5 text-content-subtle"
            aria-hidden="true"
          />
          {{ getBack.name }}
        </Link>
      </nav>
      <nav
        class="hidden sm:flex items-center text-sm leading-5 font-medium"
        :aria-label="trans('Breadcrumb')"
      >
        <template
          v-for="breadcrumb of breadcrumbs"
          :key="breadcrumb.route"
        >
          <Link
            :href="breadcrumb.route"
            class="text-content-muted hover:text-content-secondary rounded-sm transition duration-150 ease-in-out focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
          >
            {{ breadcrumb.name }}
          </Link>
          <ChevronRightIcon
            v-if="breadcrumb !== getBack"
            class="shrink-0 mx-2 h-5 w-5 text-content-subtle"
            aria-hidden="true"
          />
        </template>
      </nav>
    </div>
    <div class="mt-2 md:flex md:items-center md:justify-between">
      <div class="flex-1 min-w-0">
        <h1 class="text-2xl font-bold leading-7 text-content sm:text-3xl sm:leading-9 sm:truncate">
          {{ pageTitle }}
          <slot />
        </h1>
      </div>
      <div
        v-if="$slots.secondary || $slots.primary"
        class="mt-4 shrink-0 flex flex-wrap gap-3 md:mt-0 md:ml-4"
      >
        <slot name="secondary" />
        <slot name="primary" />
      </div>
    </div>
  </div>
</template>
