<template>
  <div class="flex min-h-screen flex-col justify-center bg-surface px-4 py-12 sm:px-6 lg:px-8">
    <AppHead :app-title="trans('Onboarding')" />
    <Toasts class="z-40" />
    <main class="mx-auto w-full max-w-6xl">
      <div class="mb-8 flex justify-center sm:mb-12">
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
      <Introduction
        v-if="step === 1"
        :main-character-id="mainCharacterId"
      >
        <Button
          variant="primary"
          button-size="large"
          class="w-full sm:w-auto"
          :href="nextUrl"
        >
          {{ trans('Next') }}
        </Button>
      </Introduction>
      <OnboardingEnlistment
        v-if="step === 2"
        :enlistments="user_enlistments"
      >
        <Button
          variant="primary"
          button-size="large"
          class="w-full sm:w-auto"
          :href="nextUrl"
        >
          {{ trans('Next') }}
        </Button>
      </OnboardingEnlistment>
      <AddCharacters
        v-if="step === 3"
        :characters="characters"
      >
        <Button
          :key="character_enlistments.length"
          variant="primary"
          button-size="large"
          class="w-full sm:w-auto"
          :method="character_enlistments.length > 0 ? 'get' : 'post'"
          :href="nextUrl"
        >
          {{ trans(character_enlistments.length > 0 ? 'Next' : 'Finish') }}
        </Button>
      </AddCharacters>
      <OnboardingEnlistment
        v-if="step === 4"
        :enlistments="character_enlistments"
      >
        <Button
          variant="primary"
          button-size="large"
          class="w-full sm:w-auto"
          :href="nextUrl"
          method="post"
        >
          {{ trans('Finish') }}
        </Button>
      </OnboardingEnlistment>
    </main>
  </div>
</template>

<script>
export default {
    layout: null,
}
</script>

<script setup>
import { computed } from "vue";
import AppHead from "@/Shared/AppHead.vue";
import Button from "@/Shared/Layout/Button.vue";
import OnboardingEnlistment from "@/Pages/Onboarding/OnboardingEnlistment.vue";
import Introduction from "@/Pages/Onboarding/Introduction.vue";
import AddCharacters from "@/Pages/Onboarding/AddCharacters.vue";
import Toasts from "@/Shared/Toasts/Toasts.vue";
import { index as onboardingIndex } from "@/actions/Seatplus/Web/Http/Controllers/Onboarding/OnboardingController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
    enlistments: {
        required: true,
        type: Array
    },
    characters: {
        required: true,
        type: Array
    },
    mainCharacterId: {
        required: true,
        type: Number
    },
    step: {
        required: true,
        type: Number
    }
})

const user_enlistments = computed(() => {
    return props.enlistments.filter(enlistment => enlistment.type === 'user')
})

const character_enlistments = computed(() => {
    return props.enlistments.filter(enlistment => enlistment.type === 'character')
})

const nextUrl = computed(() => {

    // Onboarding maps to a single route; `step` is a query param.
    if(props.step === 1) {
        return onboardingIndex.url({ query: { step: user_enlistments.value.length > 0 ? 2 : 3 } })
    }

    if(props.step > 1) {
        return onboardingIndex.url({ query: { step: props.step + 1 } })
    }

    return null
})

</script>

