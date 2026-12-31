<template>
  <Card class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
      <div class="flex min-w-0 items-center gap-3">
        <EveImage
          :object="{ corporation_id: posting.corporation.corporation_id, name: '' }"
          :size="64"
          tailwind_class="h-10 w-10 rounded"
        />
        <div class="min-w-0">
          <SectionHeading size="medium">
            [{{ posting.corporation.ticker }}] {{ posting.corporation.name }}
          </SectionHeading>
          <p
            v-if="posting.corporation.alliance"
            class="text-sm text-content-muted"
          >
            {{ posting.corporation.alliance.name }}
          </p>
        </div>
      </div>
      <Badge :variant="posting.type === 'user' ? 'accent' : 'neutral'">
        {{ posting.type === 'user' ? trans('Whole account') : trans('Single character') }}
      </Badge>
    </div>

    <div class="space-y-3">
      <SectionHeading
        :level="3"
        size="small"
      >
        {{ trans('Review stages') }}
      </SectionHeading>
      <p class="max-w-4xl text-xs text-content-muted">
        {{ trans('Applications advance through these stages in order. The dropdown sets who reviews each stage: Any recruiter lets anyone allowed to accept or deny applications for this corporation review it, or pick a control group to restrict that stage to its members (e.g. stage 1 “Junior HR”, stage 2 “Senior HR”).') }}
      </p>

      <div
        v-for="(stage, index) in form.stages"
        :key="index"
        class="grid grid-cols-[1.25rem_minmax(0,1fr)_1.75rem] items-start gap-2 sm:grid-cols-[1.25rem_minmax(0,1fr)_16rem_1.75rem]"
      >
        <span class="pt-2 text-right text-sm text-content-muted tabular-nums">{{ index + 1 }}.</span>
        <TextField
          :id="`stage-${posting.corporation_id}-${index}`"
          v-model="stage.label"
          :label="trans('Name of stage :number', { number: index + 1 })"
          hide-label
          :placeholder="trans('Stage name (e.g. Interview)')"
          :error="stageError(index)"
        />
        <SelectField
          v-model="stage.role_id"
          :label="trans('Reviewer of stage :number', { number: index + 1 })"
          hide-label
          :title="trans('Who can review this stage')"
          class="col-start-2 row-start-2 sm:col-start-auto sm:row-start-auto"
        >
          <option :value="null">
            {{ trans('Any recruiter (no group)') }}
          </option>
          <option
            v-for="group in controlGroups"
            :key="group.id"
            :value="group.id"
          >
            {{ group.name }}
          </option>
        </SelectField>
        <IconButton
          v-if="form.stages.length > 1"
          :icon="XMarkIcon"
          :label="trans('Remove stage :number', { number: index + 1 })"
          variant="danger"
          class="col-start-3 row-start-1 mt-1 sm:col-start-auto sm:row-start-auto"
          @click="removeStage(index)"
        />
      </div>

      <p
        v-if="form.stages.length === 1"
        class="pl-7 text-xs text-content-muted"
      >
        {{ trans('A posting keeps at least one stage.') }}
      </p>

      <div
        v-if="form.errors.stages"
        class="text-sm text-danger-content"
      >
        {{ firstError(form.errors.stages) }}
      </div>

      <Button
        variant="link"
        @click="addStage"
      >
        + {{ trans('Add stage') }}
      </Button>
    </div>

    <Disclosure
      v-slot="{ open }"
      as="div"
      class="space-y-4 border-t border-line pt-4"
    >
      <DisclosureButton
        :as="Button"
        variant="link"
      >
        {{ open ? trans('Hide watchlist') : trans('Manage watchlist') }}
        <Badge
          v-if="watchlistCount > 0"
          variant="accent"
          :title="trans('Items, regions and systems on this watchlist')"
        >
          {{ trans(':count set', { count: watchlistCount }) }}
        </Badge>
      </DisclosureButton>

      <DisclosurePanel class="space-y-4">
        <p class="max-w-4xl text-xs text-content-muted">
          {{ trans('Items, assets and contracts matching this watchlist are highlighted while reviewing an applicant (and, later, while observing an employee). Saved together with the review stages.') }}
        </p>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <EsiMultiselect
            v-model="form.regions"
            :categories="['region']"
            :label="trans('Regions')"
            :placeholder="trans('Search for a region')"
          />
          <EsiMultiselect
            v-model="form.systems"
            :categories="['solar_system']"
            :label="trans('Solar systems')"
            :placeholder="trans('Search for a solar system')"
          />
        </div>

        <div>
          <p class="text-sm font-medium text-content-secondary">
            {{ trans('Item types, groups or categories') }}
          </p>
          <Autosuggest
            :placeholder="trans('Search for items')"
            clear-on-select
            @selected-object="addItem"
          />
          <div
            v-if="form.items.length > 0"
            class="mt-2 flex flex-wrap gap-2"
          >
            <DismissibleButton
              v-for="item in form.items"
              :id="item.id"
              :key="item.id"
              :name="item.name"
              @remove="removeItem"
            />
          </div>
        </div>
      </DisclosurePanel>
    </Disclosure>

    <Disclosure
      v-slot="{ open }"
      as="div"
      class="space-y-4 border-t border-line pt-4"
    >
      <DisclosureButton
        :as="Button"
        variant="link"
      >
        {{ open ? trans('Hide corporation-wide SSO scopes') : trans('Manage corporation-wide SSO scopes') }}
        <Badge
          v-if="form.selected_scopes.length > 0"
          variant="accent"
          :title="trans('ESI scopes characters must grant for this corporation')"
        >
          {{ trans(':count required', { count: form.selected_scopes.length }) }}
        </Badge>
      </DisclosureButton>

      <DisclosurePanel class="space-y-4">
        <div class="space-y-1 rounded-md border border-warning-line bg-warning-surface p-3">
          <p class="text-xs font-medium text-warning-content">
            {{ trans('This edits the corporation\'s SSO requirement, not a posting-only setting.') }}
          </p>
          <p class="text-xs text-warning-content-muted">
            {{ trans('The same record is used by Server Settings → SSO Setting (superuser only), by member compliance and by Observation. Characters must have granted these ESI scopes to be compliant for this corporation, so changes here apply to every character in it, not only to applicants.') }}
          </p>
          <p class="text-xs text-warning-content-muted">
            {{ posting.required_scopes_type
              ? trans('Applies to: :level — kept as configured; only Server Settings → SSO Setting can change the level.', { level: scopeTypeLabel })
              : trans('Applies to: :level', { level: scopeTypeLabel }) }}
          </p>
        </div>

        <CharacterScopes
          v-model:selected-scopes="form.selected_scopes"
          :scopes="availableScopes.character"
        />
        <CorporationScopes
          v-model:selected-scopes="form.selected_scopes"
          :scopes="availableScopes.corporation"
        />
      </DisclosurePanel>
    </Disclosure>

    <div class="flex items-center justify-between gap-4 border-t border-line pt-4">
      <Button
        variant="danger-link"
        :disabled="closeForm.processing"
        @click="close"
      >
        {{ trans('Close posting') }}
      </Button>
      <Button
        variant="primary"
        :disabled="form.processing"
        @click="save"
      >
        {{ trans('Save posting') }}
      </Button>
    </div>

    <ModalWithFooter v-model="confirmScopeClearing">
      <template #title>
        {{ trans('Remove the SSO requirement of :name?', { name: posting.corporation.name }) }}
      </template>
      <template #description>
        {{ trans('Saving with nothing selected deletes the corporation\'s SSO requirement outright: the corporation leaves Observation and member compliance, no scope is asked of its applicants or members any more, and the configured level (:level) is lost — adding scopes back later starts again from the default level.', { level: scopeTypeLabel }) }}
      </template>
      <template #buttons>
        <Button
          variant="danger"
          class="w-full sm:w-auto"
          @click="submit"
        >
          {{ trans('Remove and save') }}
        </Button>
      </template>
    </ModalWithFooter>
  </Card>
</template>

<script setup>
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import { Disclosure, DisclosureButton, DisclosurePanel } from "@headlessui/vue";
import { XMarkIcon } from "@heroicons/vue/24/outline";
import EveImage from "@/Shared/EveImage.vue";
import EsiMultiselect from "@/Shared/Components/EsiMultiselect.vue";
import Autosuggest from "@/Shared/Components/Autosuggest.vue";
import Badge from "@/Shared/Layout/Badge.vue";
import Button from "@/Shared/Layout/Button.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import IconButton from "@/Shared/Layout/IconButton.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import SelectField from "@/Shared/Layout/Forms/SelectField.vue";
import TextField from "@/Shared/Layout/Forms/TextField.vue";
import DismissibleButton from "@/Shared/Layout/Buttons/DismissibleButton.vue";
import CharacterScopes from "@/Pages/Configuration/Scopes/CharacterScopes.vue";
import CorporationScopes from "@/Pages/Configuration/Scopes/CorporationScopes.vue";
import ModalWithFooter from "@/Shared/Modals/ModalWithFooter.vue";
import { firstError } from "@/Functions/firstError";
import { useTranslations } from "@/composables/useTranslations";

const props = defineProps({
  posting: {
    required: true,
    type: Object,
  },
  controlGroups: {
    required: true,
    type: Array,
  },
  availableScopes: {
    required: true,
    type: Object,
  },
});

const { trans } = useTranslations();

// One form covers the whole posting configuration: its review stages, watchlist and required scopes.
const form = useForm({
  stages: props.posting.stages.map((stage) => ({
    label: stage.label,
    role_id: stage.role_id,
  })),
  systems: props.posting.watched.systems,
  regions: props.posting.watched.regions,
  items: props.posting.watched.items,
  selected_scopes: props.posting.required_scopes ?? [],
});

const closeForm = useForm({});

const confirmScopeClearing = ref(false);

// Surfaced on the (collapsed) toggle so a configured watchlist is visible at a glance.
const watchlistCount = computed(() => form.systems.length + form.regions.length + form.items.length);

// How far a configured requirement reaches, in the words of Server Settings -> SSO Setting.
const scopeTypeLabel = computed(() => ({
  default: trans("only the characters in this corporation"),
  user: trans("every character of an account with a character in this corporation"),
  global: trans("every character in this installation"),
}[props.posting.required_scopes_type] ?? trans("nothing yet — no requirement is configured")));

// Only a save that removes an existing requirement is destructive and worth a modal.
const clearsRequiredScopes = computed(
  () => form.selected_scopes.length === 0 && (props.posting.required_scopes?.length ?? 0) > 0,
);

function addStage() {
  form.stages.push({ label: "", role_id: null });
}

function stageError(index) {
  return firstError(form.errors[`stages.${index}.label`]);
}

function removeStage(index) {
  form.clearErrors();
  form.stages.splice(index, 1);
}

function addItem(selection) {
  if (!form.items.some((item) => item.id === selection.id)) {
    form.items.push(selection);
  }
}

function removeItem(id) {
  form.items = form.items.filter((item) => item.id !== id);
}

function save() {
  if (clearsRequiredScopes.value) {
    confirmScopeClearing.value = true;

    return;
  }

  submit();
}

function submit() {
  confirmScopeClearing.value = false;

  form.put(props.posting.save_url, {
    preserveScroll: true,
  });
}

function close() {
  closeForm.delete(props.posting.close_url, {
    preserveScroll: true,
  });
}
</script>
