<template>
  <div class="space-y-3">
    <PageHeader :breadcrumbs="breadcrumbs">
      User Application
      <template #primary>
        <HeaderButton
          v-if="can_impersonate"
          :secondary="true"
          @click="impersonate"
        >
          Impersonate
        </HeaderButton>
      </template>
    </PageHeader>

    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-3">
      <div class="min-w-0 lg:col-span-2">
        <TabComponent
          :recruit="recruit"
          :watchlist="watchlist"
          :application="application"
          :target-corporation="application.corporation"
          :location-url="locationUrl"
        />
      </div>

      <Card class="rounded-lg">
        <h2 class="text-lg leading-6 font-medium text-content">
          Application of {{ recruit.main_character.name }}
        </h2>
        <p class="mt-2 text-sm text-content-muted">
          This will decide if the following {{ recruit.characters.length === 1 ? 'character is' : 'characters are' }} allowed to join the corporation:
          <span class="font-medium text-content">{{ characters }}</span>
        </p>
        <p class="mt-2 text-sm text-content-muted">
          Remember to invite them in game as well.
        </p>

        <dl class="mt-4">
          <UpdateCharacterComponent
            v-for="character in recruit.characters"
            :key="character.character_id"
            :character="character"
            :application-id="application.id"
          />
        </dl>

        <form
          v-if="application.status === 'open'"
          class="mt-2 space-y-6 border-t border-line pt-6"
          novalidate
          @submit.prevent="submit"
        >
          <fieldset aria-describedby="decision-description">
            <legend class="text-sm font-medium text-content">
              Decision
            </legend>
            <p
              id="decision-description"
              class="mt-1 text-sm text-content-muted"
            >
              Decide if the recruit should be accepted to corporation or not.
            </p>
            <div class="mt-4 space-y-4">
              <div class="flex items-center">
                <input
                  id="accept_application"
                  v-model="form.decision"
                  value="accepted"
                  name="decision"
                  type="radio"
                  class="h-4 w-4 border-content-muted bg-surface-raised text-accent-solid checked:border-transparent checked:bg-accent-solid focus:ring-focus focus:ring-offset-surface-raised"
                >
                <label
                  for="accept_application"
                  class="ml-3 text-sm font-medium text-content-secondary"
                >
                  Accept application
                </label>
              </div>
              <div class="flex items-center">
                <input
                  id="reject_application"
                  v-model="form.decision"
                  value="rejected"
                  name="decision"
                  type="radio"
                  class="h-4 w-4 border-content-muted bg-surface-raised text-accent-solid checked:border-transparent checked:bg-accent-solid focus:ring-focus focus:ring-offset-surface-raised"
                >
                <label
                  for="reject_application"
                  class="ml-3 text-sm font-medium text-content-secondary"
                >
                  Reject application
                </label>
              </div>
            </div>
          </fieldset>

          <div v-if="form.decision === 'rejected'">
            <label
              for="explanation"
              class="block text-sm font-medium text-content"
            >
              Explanation
            </label>
            <p
              id="explanation-description"
              class="mt-1 text-sm text-content-muted"
            >
              Write a few sentences about the decision, so that recruiters can learn from it in the future.
            </p>
            <textarea
              id="explanation"
              v-model="form.explanation"
              rows="3"
              required
              class="mt-2 block w-full rounded-md shadow-xs sm:text-sm"
              :class="form.errors.explanation ? 'border-danger-line focus:border-danger-solid focus:ring-danger-solid' : 'border-line-strong focus:border-focus focus:ring-focus'"
              :aria-invalid="Boolean(form.errors.explanation)"
              :aria-describedby="form.errors.explanation ? 'explanation-error explanation-description' : 'explanation-description'"
            />
            <p
              v-if="form.errors.explanation"
              id="explanation-error"
              role="alert"
              class="mt-2 text-sm text-danger-content"
            >
              {{ firstError(form.errors.explanation) }}
            </p>
          </div>

          <Button
            type="submit"
            variant="primary"
            :is-inertia-button="false"
            :disabled="!form.decision || form.processing"
            class="w-full"
          >
            Submit review
          </Button>
        </form>
      </Card>
    </div>
  </div>
</template>

<script setup>
import { computed, provide } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import HeaderButton from "@/Shared/Layout/HeaderButton.vue";
import TabComponent from "@/Shared/Components/CharacterInspection/TabComponent.vue";
import Button from "@/Shared/Layout/Button.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import UpdateCharacterComponent from "@/Shared/Components/CharacterInspection/UpdateCharacterComponent.vue";
import ImpersonateRecruit from "@/actions/Seatplus/Web/Http/Controllers/Recruitment/ImpersonateRecruit";
import { contract, item, location, reviewApplication } from "@/actions/Seatplus/Web/Http/Controllers/Recruitment/ApplicationsController";
import { reviews } from "@/routes/recruitment";
import { firstError } from "@/Functions/firstError";

const props = defineProps({
    recruit: {
        required: true,
        type: Object
    },
    application: {
        required: true,
        type: Object
    },
    // eslint-disable-next-line vue/prop-name-casing -- controller-provided Inertia prop; mirrors the PHP payload key
    can_impersonate: {
        required: true,
        type: Boolean
    },
    watchlist: {
        required: true,
        type: Object
    },
    activeSidebarElement: {
        required: true,
        type: String
    }
});

const breadcrumbs = [{ name: 'Reviews', route: reviews.url() }]

const form = useForm({
    decision: null,
    explanation: null
})

const characters = computed(() => _.map(props.recruit.characters, (character) => character.name).join(', '))

provide("inspectionUrls", {
    item: (item_id) => item.url({ application_id: props.application.id, item_id }),
    contract: (contract_id) => contract.url({ application_id: props.application.id, contract_id }),
})

function locationUrl(location_id, options) {
    return location.url({ application_id: props.application.id, location_id }, options)
}

function impersonate() {
    return router.post(ImpersonateRecruit.url(props.application.id))
}

function submit() {
    form.post(reviewApplication.url(props.application.id));
}
</script>
