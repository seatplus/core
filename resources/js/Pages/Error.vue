<template>
  <div class="flex min-h-screen flex-col bg-surface px-4 pt-16 pb-12 sm:px-6 lg:px-8">
    <Head :title="`${title} - Seatplus`" />
    <main class="mx-auto flex w-full max-w-7xl grow flex-col justify-center">
      <div class="flex shrink-0 justify-center">
        <a
          href="/"
          class="inline-flex rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        >
          <img
            class="h-12 w-auto"
            src="/img/seat_plus_logo.svg"
            alt="Seat Plus"
          >
        </a>
      </div>
      <div class="py-16 text-center">
        <p class="text-base font-semibold text-accent">
          {{ status }}
        </p>
        <h1 class="mt-2 text-4xl font-bold tracking-tight text-content sm:text-5xl">
          {{ title }}
        </h1>
        <p class="mt-2 text-base text-content-muted">
          {{ description }}
        </p>
        <div class="mt-6">
          <Button
            as="a"
            :href="homeUrl"
            variant="link"
            button-size="large"
          >
            {{ trans('Go back home') }}
            <span aria-hidden="true">&rarr;</span>
          </Button>
        </div>
      </div>
    </main>
    <footer class="mx-auto w-full max-w-7xl shrink-0">
      <nav
        class="flex justify-center gap-4"
        :aria-label="trans('Support')"
      >
        <a
          href="https://github.com/seatplus/core/issues/new"
          class="rounded-md text-sm font-medium text-content-muted hover:text-content-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        >{{ trans('Contact Support') }}</a>
        <span
          class="border-l border-line-strong"
          aria-hidden="true"
        />
        <a
          href="https://discord.gg/sgvp7HMBPX"
          class="rounded-md text-sm font-medium text-content-muted hover:text-content-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        >{{ trans('Discord') }}</a>
      </nav>
    </footer>
  </div>
</template>

<script>
export default {
    layout: null,
}
</script>

<script setup>
import { computed } from "vue";
import { Head } from '@inertiajs/vue3';
import Button from "@/Shared/Layout/Button.vue";
import { home } from "@/actions/Seatplus/Web/Http/Controllers/HomeController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
    status: {
        type: Number,
        required: true
    }
});

const homeUrl = home.url()

const title = computed(() => ({
    503: trans('Service Unavailable'),
    500: trans('Server Error'),
    404: trans('Page Not Found'),
    403: trans('Forbidden'),
}[props.status]))

const description = computed(() => ({
    503: trans('Sorry, we are doing some maintenance. Please check back soon.'),
    500: trans('Whoops, something went wrong on our servers.'),
    404: trans('Sorry, the page you are looking for could not be found.'),
    403: trans('Sorry, you are forbidden from accessing this page.'),
}[props.status]))
</script>
