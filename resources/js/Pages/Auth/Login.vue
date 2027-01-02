<template>
  <div class="px-4 sm:mx-auto sm:w-full sm:max-w-md sm:px-0">
    <AppHead :app-title="trans('Login')" />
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

    <Button
      external
      :href="ssoUrl"
      variant="primary"
      class="mt-8 w-full"
    >
      <LockClosedIcon
        class="-ml-1 mr-2 h-5 w-5"
        aria-hidden="true"
      />
      {{ trans('Sign in') }}
    </Button>

    <p class="mt-4 text-center text-sm text-content-muted">
      {{ trans('When you log in, this instance links your characters and uses their data for corporation management and recruitment.') }}
      <Link
        :href="privacyUrl"
        class="font-medium text-accent hover:underline"
      >
        {{ trans('Privacy') }}
      </Link>
    </p>
    <p class="mt-2 text-center text-sm">
      <Link
        :href="legalNoticesUrl"
        class="font-medium text-accent hover:underline"
      >
        {{ trans('Legal notices') }}
      </Link>
    </p>

    <div class="mt-6 flex justify-center">
      <SelectField
        v-model="selectedLocale"
        :label="trans('Language')"
        hide-label
        @change="switchLocale"
      >
        <option
          v-for="code in locales"
          :key="code"
          :value="code"
        >
          {{ localeName(code) }}
        </option>
      </SelectField>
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
import Button from "@/Shared/Layout/Button.vue";
import SelectField from "@/Shared/Layout/Forms/SelectField.vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import { LockClosedIcon } from "@heroicons/vue/20/solid";
import { localeName } from "@/i18n/localeName";
import LegalNoticesController from "@/actions/Seatplus/Web/Http/Controllers/LegalNoticesController";
import { update as postLocale } from "@/actions/Seatplus/Web/Http/Controllers/LocaleController";
import { show as showPrivacy } from "@/actions/Seatplus/Web/Http/Controllers/PrivacyController";
import RedirectSSOController from "@/actions/Seatplus/Auth/Http/Controllers/Auth/RedirectSSOController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const page = usePage();

const selectedLocale = ref(page.props.locale)

const locales = computed(() => page.props.locales || [])

const privacyUrl = showPrivacy.url()
const legalNoticesUrl = LegalNoticesController.url()

const ssoUrl = computed(() => RedirectSSOController.url())

// The redirect back brings the texts of the new language, no full page reload needed.
function switchLocale() {
    router.post(postLocale.url(), { locale: selectedLocale.value }, {
        preserveScroll: true,
    })
}
</script>
