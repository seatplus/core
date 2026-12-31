<template>
  <div class="space-y-3">
    <PageHeader page-title="Manage Recruitment">
      <template #primary>
        <HeaderButton
          :secondary="showOpenForm || postings.length > 0"
          :aria-expanded="showOpenForm"
          @click="showOpenForm = !showOpenForm"
        >
          Open posting
        </HeaderButton>
      </template>
    </PageHeader>

    <div
      v-if="showOpenForm"
      class="space-y-6 rounded-lg bg-surface-raised p-4 shadow-sm dark:ring-1 dark:ring-line sm:p-6"
    >
      <h2 class="text-lg leading-6 font-medium text-content">
        Open a corporation for recruitment
      </h2>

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
          <label class="flex items-start gap-3 text-sm text-content">
            <input
              v-model="openForm.type"
              type="radio"
              name="posting-type"
              value="user"
              class="mt-0.5 h-4 w-4 shrink-0 border-content-muted bg-surface-raised text-accent-solid checked:border-transparent checked:bg-accent-solid focus:ring-focus focus:ring-offset-surface-raised"
            >
            <span>Whole account (every character must meet the scope requirements)</span>
          </label>
          <label class="flex items-start gap-3 text-sm text-content">
            <input
              v-model="openForm.type"
              type="radio"
              name="posting-type"
              value="character"
              class="mt-0.5 h-4 w-4 shrink-0 border-content-muted bg-surface-raised text-accent-solid checked:border-transparent checked:bg-accent-solid focus:ring-focus focus:ring-offset-surface-raised"
            >
            <span>Single character</span>
          </label>
        </div>
      </div>

      <div class="flex justify-end">
        <Button
          variant="primary"
          :is-inertia-button="false"
          :disabled="openForm.processing || !openForm.corporation"
          @click="submitOpen"
        >
          Open posting
        </Button>
      </div>
    </div>

    <div
      v-if="postings.length === 0"
      class="text-center py-12"
    >
      <ClipboardDocumentListIcon
        class="mx-auto h-12 w-12 text-content-subtle"
        aria-hidden="true"
      />
      <h2 class="mt-2 text-sm font-semibold text-content">
        No postings yet
      </h2>
      <p class="mt-1 text-sm text-content-muted">
        Open a corporation for recruitment to start receiving applications.
      </p>
    </div>

    <ManagePostingCard
      v-for="posting in postings"
      :key="posting.corporation_id"
      :posting="posting"
      :control-groups="controlGroups"
      :available-scopes="availableScopes"
    />
  </div>
</template>

<script setup>
import { ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import { ClipboardDocumentListIcon } from "@heroicons/vue/24/outline";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import Button from "@/Shared/Layout/Button.vue";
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

const showOpenForm = ref(false);

const openForm = useForm({
  corporation: null,
  type: "user",
});

function submitOpen() {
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
        showOpenForm.value = false;
      },
    });
}
</script>
