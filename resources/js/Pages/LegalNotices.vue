<template>
  <main class="mx-auto w-full max-w-3xl px-4 sm:px-0">
    <AppHead :app-title="trans('Legal notices')" />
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
      {{ trans('Legal notices') }}
    </h1>

    <div class="mt-6 space-y-6">
      <Card as="section">
        <h2 class="text-lg font-semibold text-content">
          {{ EVE_ONLINE }}
        </h2>
        <p
          class="mt-2 text-sm leading-6 text-content-secondary"
          lang="en"
        >
          {{ CCP_NOTICE }}
        </p>
        <p class="mt-2 text-sm leading-6 text-content-secondary">
          {{ trans('Seatplus is an independent project. CCP does not operate or endorse it.') }}
        </p>
      </Card>

      <Card
        v-for="work in works"
        :key="work.name"
        as="section"
      >
        <h2 class="text-lg font-semibold text-content">
          {{ work.name }}
        </h2>
        <p class="mt-2 text-sm leading-6 text-content-secondary">
          {{ work.description }}
        </p>
        <details class="mt-2 text-sm">
          <summary class="cursor-pointer rounded-md font-medium text-accent hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus">
            {{ trans('Show the license of :name', { name: work.name }) }}
          </summary>
          <p
            class="mt-2 leading-6 wrap-anywhere whitespace-pre-line text-content-secondary"
            lang="en"
          >
            {{ work.license }}
          </p>
        </details>
      </Card>

      <Card as="section">
        <h2 class="text-lg font-semibold text-content">
          {{ trans('Libraries') }}
        </h2>
        <p class="mt-2 text-sm leading-6 text-content-secondary">
          {{ trans('Your browser also loads open source libraries as a part of Seatplus.') }}
        </p>
        <a
          :href="libraries_url"
          class="mt-2 inline-block rounded-md text-sm font-medium text-accent hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        >
          {{ trans('Show the licenses of the libraries') }}
        </a>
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
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import { ArrowLeftIcon } from "@heroicons/vue/20/solid";
import AppHead from "@/Shared/AppHead.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import { useTranslations } from "@/composables/useTranslations";
import interLicense from "../../fonts/inter/LICENSE.txt?raw";
import seatplusLicense from "../../../LICENSE?raw";

const EVE_ONLINE = 'EVE Online'

// The developer license of CCP prescribes this wording, so it is not translated.
const CCP_NOTICE = '© 2014 CCP hf. All rights reserved. "EVE", "EVE Online", "CCP", and all related logos and images are trademarks or registered trademarks of CCP hf.'

const { trans } = useTranslations();

defineProps({
    // eslint-disable-next-line vue/prop-name-casing -- payload keys stay snake_case
    libraries_url: {
        type: String,
        required: true,
    },
});

const works = computed(() => [
    {
        name: 'Seatplus',
        description: trans('Seatplus is open source software under the MIT license.'),
        license: seatplusLicense,
    },
    {
        name: 'Inter',
        description: trans('The font Inter is used under the SIL Open Font License.'),
        license: interLicense,
    },
])
</script>
