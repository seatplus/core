<template>
  <div class="space-y-3">
    <PageHeader :breadcrumbs="breadcrumbs">
      {{ trans('User Application') }}
      <template #primary>
        <HeaderButton
          v-if="can_impersonate"
          :secondary="true"
          @click="impersonate"
        >
          {{ trans('Impersonate') }}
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

      <Card>
        <SectionHeading>
          {{ trans('Application of :name', { name: recruit.main_character.name }) }}
        </SectionHeading>
        <p class="mt-2 text-sm text-content-muted">
          {{ trans_choice('This will decide if the following character is allowed to join the corporation:|This will decide if the following characters are allowed to join the corporation:', recruit.characters.length) }}
          <span class="font-medium text-content">{{ characters }}</span>
        </p>
        <p class="mt-2 text-sm text-content-muted">
          {{ trans('Remember to invite them in game as well.') }}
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
              {{ trans('Decision') }}
            </legend>
            <p
              id="decision-description"
              class="mt-1 text-sm text-content-muted"
            >
              {{ trans('Decide if the recruit should be accepted to corporation or not.') }}
            </p>
            <div class="mt-4 space-y-4">
              <ChoiceField
                id="accept_application"
                v-model="form.decision"
                type="radio"
                name="decision"
                value="accepted"
                :label="trans('Accept application')"
              />
              <ChoiceField
                id="reject_application"
                v-model="form.decision"
                type="radio"
                name="decision"
                value="rejected"
                :label="trans('Reject application')"
              />
            </div>
          </fieldset>

          <TextareaField
            v-if="form.decision === 'rejected'"
            id="explanation"
            v-model="form.explanation"
            :label="trans('Explanation')"
            :help="trans('Write a few sentences about the decision, so that recruiters can learn from it in the future.')"
            :error="form.errors.explanation"
            required
          />

          <Button
            type="submit"
            variant="primary"
            :disabled="!form.decision || form.processing"
            class="w-full"
          >
            {{ trans('Submit review') }}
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
import ChoiceField from "@/Shared/Layout/Forms/ChoiceField.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import TextareaField from "@/Shared/Layout/Forms/TextareaField.vue";
import UpdateCharacterComponent from "@/Shared/Components/CharacterInspection/UpdateCharacterComponent.vue";
import ImpersonateRecruit from "@/actions/Seatplus/Web/Http/Controllers/Recruitment/ImpersonateRecruit";
import { contract, item, location, reviewApplication } from "@/actions/Seatplus/Web/Http/Controllers/Recruitment/ApplicationsController";
import { reviews } from "@/routes/recruitment";
import { useTranslations } from "@/composables/useTranslations";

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

const { trans, trans_choice } = useTranslations()

const breadcrumbs = computed(() => [{ name: trans('Reviews'), route: reviews.url() }])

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
