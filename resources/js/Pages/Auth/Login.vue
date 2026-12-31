<template>
  <div class="px-4 sm:mx-auto sm:w-full sm:max-w-md sm:px-0">
    <AppHead app-title="Login" />
    <div class="text-center">
      <img
        class="mx-auto h-12 w-auto"
        src="/img/seat_plus_logo.svg"
        alt="Seat Plus"
      >
      <h1 class="mt-6 text-3xl leading-9 font-extrabold text-content">
        SeAT plus
      </h1>
      <p class="mt-2 text-sm leading-5 text-content-secondary">
        {{ trans('web::auth.login_welcome') }}
      </p>
    </div>

    <a
      :href="ssoUrl"
      class="mt-8 flex w-full items-center justify-center gap-2 rounded-md bg-accent-solid px-4 py-2 text-sm font-medium text-solid-content shadow-xs transition-colors duration-150 ease-in-out hover:bg-accent-solid-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
    >
      <LockClosedIcon
        class="h-5 w-5"
        aria-hidden="true"
      />
      Sign in
    </a>

    <div class="mt-6 flex justify-center">
      <select
        v-model="selectedLocale"
        aria-label="Language"
        class="rounded-md border-line-strong bg-surface-raised text-sm text-content-secondary shadow-xs focus:border-focus focus:ring-focus"
        @change="switchLocale"
      >
        <option
          v-for="code in locales"
          :key="code"
          :value="code"
        >
          {{ localeName(code) }}
        </option>
      </select>
    </div>
  </div>
</template>

<script>
import EmptyLayout from "@/Shared/Layout/AuthLayout/EmptyLayout.vue";

export default {
    layout: EmptyLayout,
}
</script>

<script setup>
import { computed, ref } from "vue";
import AppHead from "@/Shared/AppHead.vue";
import { router, usePage } from "@inertiajs/vue3";
import { LockClosedIcon } from "@heroicons/vue/20/solid";
import { localeName } from "@/i18n/localeName";
import { update as postLocale } from "@/actions/Seatplus/Web/Http/Controllers/LocaleController";
import RedirectSSOController from "@/actions/Seatplus/Auth/Http/Controllers/Auth/RedirectSSOController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const page = usePage();

const selectedLocale = ref(page.props.locale)

const locales = computed(() => page.props.locales || [])

const ssoUrl = computed(() => RedirectSSOController.url())

// `translations` is a reactive Inertia prop now — the redirect back re-renders
// in the newly-selected language without a full page reload.
function switchLocale() {
    router.post(postLocale.url(), { locale: selectedLocale.value }, {
        preserveScroll: true,
    })
}
</script>
