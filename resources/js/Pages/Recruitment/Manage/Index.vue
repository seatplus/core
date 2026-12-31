<template>
  <Disclosure
    v-slot="{ open, close }"
    as="div"
    class="space-y-3"
  >
    <PageHeader page-title="Manage Recruitment">
      <template #primary>
        <DisclosureButton
          :as="HeaderButton"
          :secondary="open || postings.length > 0"
        >
          Open posting
        </DisclosureButton>
      </template>
    </PageHeader>

    <DisclosurePanel
      :as="Card"
      class="space-y-6"
    >
      <SectionHeading>
        Open a corporation for recruitment
      </SectionHeading>

      <div class="sm:grid sm:grid-cols-3 sm:gap-4 sm:items-start">
        <p
          class="text-sm font-medium text-content-secondary sm:pt-3"
          aria-hidden="true"
        >
          Corporation
        </p>
        <div class="mt-1 sm:mt-0 sm:col-span-2">
          <EsiAutosuggest
            :categories="['corporation']"
            label="Corporation"
            :show-label="false"
            placeholder="Search any corporation"
            @selected-object="selection => openForm.corporation = selection"
          />
          <div
            v-if="openForm.errors.corporation_id"
            class="mt-2 text-sm text-danger-content"
          >
            {{ firstError(openForm.errors.corporation_id) }}
          </div>
        </div>
      </div>

      <div
        role="radiogroup"
        aria-labelledby="posting-type"
        class="sm:grid sm:grid-cols-3 sm:gap-4 sm:items-start"
      >
        <p
          id="posting-type"
          class="text-sm font-medium text-content-secondary"
        >
          Type
        </p>
        <div class="mt-2 sm:mt-0 sm:col-span-2 space-y-3">
          <ChoiceField
            v-model="openForm.type"
            type="radio"
            name="posting-type"
            value="user"
            label="Whole account (every character must meet the scope requirements)"
          />
          <ChoiceField
            v-model="openForm.type"
            type="radio"
            name="posting-type"
            value="character"
            label="Single character"
          />
        </div>
      </div>

      <div class="flex justify-end">
        <Button
          variant="primary"
          :disabled="openForm.processing || !openForm.corporation"
          @click="submitOpen(close)"
        >
          Open posting
        </Button>
      </div>
    </DisclosurePanel>

    <EmptyState
      v-if="postings.length === 0"
      :icon="ClipboardDocumentListIcon"
      title="No postings yet"
      description="Open a corporation for recruitment to start receiving applications."
    />

    <ManagePostingCard
      v-for="posting in postings"
      :key="posting.corporation_id"
      :posting="posting"
      :control-groups="controlGroups"
      :available-scopes="availableScopes"
    />
  </Disclosure>
</template>

<script setup>
import { useForm } from "@inertiajs/vue3";
import { Disclosure, DisclosureButton, DisclosurePanel } from "@headlessui/vue";
import { ClipboardDocumentListIcon } from "@heroicons/vue/24/outline";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import Button from "@/Shared/Layout/Button.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import ChoiceField from "@/Shared/Layout/Forms/ChoiceField.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import HeaderButton from "@/Shared/Layout/HeaderButton.vue";
import EsiAutosuggest from "@/Shared/Components/EsiAutosuggest.vue";
import ManagePostingCard from "./ManagePostingCard.vue";
import { firstError } from "@/Functions/firstError";

const props = defineProps({
  postings: {
    required: true,
    type: Array,
  },
  controlGroups: {
    required: true,
    type: Array,
  },
  openUrl: {
    required: true,
    type: String,
  },
  availableScopes: {
    required: true,
    type: Object,
  },
});

const openForm = useForm({
  corporation: null,
  type: "user",
});

function submitOpen(closeForm) {
  openForm
    .transform((data) => ({
      // EsiAutosuggest returns the ESI entity as { id, name, category }.
      corporation_id: data.corporation?.id,
      type: data.type,
    }))
    .post(props.openUrl, {
      preserveScroll: true,
      onSuccess: () => {
        openForm.reset();
        closeForm();
      },
    });
}
</script>
