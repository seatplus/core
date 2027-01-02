<template>
  <main class="mx-auto w-full max-w-3xl px-4 sm:px-0">
    <AppHead :app-title="trans('Privacy')" />
    <Link
      href="/"
      class="rounded-md text-sm font-medium text-accent hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
    >
      <ArrowLeftIcon
        class="mr-1 inline h-4 w-4"
        aria-hidden="true"
      />
      {{ trans('Go back home') }}
    </Link>
    <h1 class="mt-4 text-3xl font-extrabold text-content">
      {{ trans('Privacy') }}
    </h1>

    <div class="mt-6 space-y-6">
      <Card as="section">
        <h2 class="text-lg font-semibold text-content">
          {{ trans('Operator of this instance') }}
        </h2>
        <p
          v-if="operator.name"
          class="mt-2 text-sm break-words text-content-secondary"
        >
          {{ operator.name }}
        </p>
        <p
          v-if="operator.contact"
          class="mt-2 text-sm break-words text-content-secondary"
        >
          {{ trans('Contact: :contact', { contact: operator.contact }) }}
        </p>
        <p
          v-else
          class="mt-2 text-sm text-warning-content-muted"
        >
          {{ trans('The operator has not provided any contact details.') }}
        </p>
      </Card>

      <Card as="section">
        <h2 class="text-lg font-semibold text-content">
          {{ trans('Built with privacy in mind') }}
        </h2>
        <p class="mt-2 text-sm text-content-secondary">
          {{ summary }}
        </p>
        <ul class="mt-3 space-y-2 text-sm text-content-secondary">
          <li
            v-for="highlight in highlights"
            :key="highlight"
            class="flex gap-2"
          >
            <CheckIcon
              class="h-5 w-5 shrink-0 text-success-icon"
              aria-hidden="true"
            />
            {{ highlight }}
          </li>
        </ul>
      </Card>

      <Card
        as="section"
        class="space-y-6"
      >
        <div
          v-for="section in sections"
          :key="section.title"
        >
          <h2 class="text-lg font-semibold text-content">
            {{ section.title }}
          </h2>
          <p class="mt-2 text-sm leading-6 whitespace-pre-line text-content-secondary">
            {{ section.text }}
          </p>
        </div>
      </Card>

      <Card
        v-if="operator.text"
        as="section"
      >
        <h2 class="text-lg font-semibold text-content">
          {{ trans('Information from the operator') }}
        </h2>
        <p class="mt-2 text-sm leading-6 break-words whitespace-pre-line text-content-secondary">
          {{ operator.text }}
        </p>
      </Card>
    </div>
  </main>
</template>

<script>
import EmptyLayout from "@/Shared/Layout/AuthLayout/EmptyLayout.vue";

export default {
    layout: EmptyLayout,
}
</script>

<script setup>
import { Link } from "@inertiajs/vue3";
import { ArrowLeftIcon, CheckIcon } from "@heroicons/vue/20/solid";
import AppHead from "@/Shared/AppHead.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

defineProps({
    operator: {
        type: Object,
        required: true,
    },
    summary: {
        type: String,
        required: true,
    },
    highlights: {
        type: Array,
        required: true,
    },
    sections: {
        type: Array,
        required: true,
    },
});
</script>
