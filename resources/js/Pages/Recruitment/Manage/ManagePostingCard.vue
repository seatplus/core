<template>
  <div class="space-y-6 rounded-lg bg-surface-raised p-4 shadow-sm dark:ring-1 dark:ring-line sm:p-6">
    <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
      <div class="flex min-w-0 items-center gap-3">
        <EveImage
          :object="{ corporation_id: posting.corporation.corporation_id, name: '' }"
          :size="64"
          tailwind_class="h-10 w-10 rounded"
        />
        <div class="min-w-0">
          <h2 class="text-base font-semibold text-content wrap-break-word">
            [{{ posting.corporation.ticker }}] {{ posting.corporation.name }}
          </h2>
          <p
            v-if="posting.corporation.alliance"
            class="text-sm text-content-muted"
          >
            {{ posting.corporation.alliance.name }}
          </p>
        </div>
      </div>
      <Badge :variant="posting.type === 'user' ? 'accent' : 'neutral'">
        {{ posting.type === 'user' ? 'Whole account' : 'Single character' }}
      </Badge>
    </div>

    <div class="space-y-3">
      <h3 class="text-xs font-medium text-content-muted uppercase tracking-wide">
        Review stages
      </h3>
      <p class="max-w-4xl text-xs text-content-muted">
        Applications advance through these stages in order. The dropdown sets <span class="font-medium text-content-secondary">who reviews</span> each stage:
        <span class="font-medium text-content-secondary">Any recruiter</span> lets anyone allowed to accept or deny applications for this corporation review it,
        or pick a control group to restrict that stage to its members (e.g. stage&nbsp;1 &ldquo;Junior HR&rdquo;, stage&nbsp;2 &ldquo;Senior HR&rdquo;).
      </p>

      <div
        v-for="(stage, index) in form.stages"
        :key="index"
        class="grid grid-cols-[1.25rem_minmax(0,1fr)_1.5rem] items-center gap-2 sm:grid-cols-[1.25rem_minmax(0,1fr)_16rem_1.5rem]"
      >
        <span class="text-right text-sm text-content-muted tabular-nums">{{ index + 1 }}.</span>
        <input
          v-model="stage.label"
          type="text"
          placeholder="Stage name (e.g. Interview)"
          :aria-label="`Name of stage ${index + 1}`"
          :aria-invalid="Boolean(stageError(index))"
          :aria-describedby="stageError(index) ? `stage-error-${posting.corporation_id}-${index}` : undefined"
          class="w-full rounded-md text-sm shadow-xs"
          :class="stageError(index) ? 'border-danger-line focus:border-danger-solid focus:ring-danger-solid' : 'border-line-strong focus:border-focus focus:ring-focus'"
        >
        <select
          v-model="stage.role_id"
          :aria-label="`Reviewer of stage ${index + 1}`"
          title="Who can review this stage"
          class="col-start-2 row-start-3 w-full rounded-md border-line-strong text-sm shadow-xs focus:border-focus focus:ring-focus sm:col-start-auto sm:row-start-auto"
        >
          <option :value="null">
            Any recruiter (no group)
          </option>
          <option
            v-for="group in controlGroups"
            :key="group.id"
            :value="group.id"
          >
            {{ group.name }}
          </option>
        </select>
        <button
          v-if="form.stages.length > 1"
          type="button"
          class="col-start-3 row-start-1 cursor-pointer justify-self-center rounded-sm text-content-subtle hover:text-danger-icon focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus sm:col-start-auto sm:row-start-auto"
          :aria-label="`Remove stage ${index + 1}`"
          @click="removeStage(index)"
        >
          <XMarkIcon
            class="h-5 w-5"
            aria-hidden="true"
          />
        </button>
        <p
          v-if="stageError(index)"
          :id="`stage-error-${posting.corporation_id}-${index}`"
          class="col-start-2 row-start-2 text-sm text-danger-content"
        >
          {{ stageError(index) }}
        </p>
      </div>

      <p
        v-if="form.stages.length === 1"
        class="pl-7 text-xs text-content-muted"
      >
        A posting keeps at least one stage.
      </p>

      <div
        v-if="form.errors.stages"
        class="text-sm text-danger-content"
      >
        {{ firstError(form.errors.stages) }}
      </div>

      <button
        type="button"
        class="cursor-pointer rounded-sm text-sm font-medium text-accent hover:text-accent-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        @click="addStage"
      >
        + Add stage
      </button>
    </div>

    <div class="space-y-4 border-t border-line pt-4">
      <button
        type="button"
        class="inline-flex items-center gap-2 cursor-pointer rounded-sm text-sm font-medium text-accent hover:text-accent-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        :aria-expanded="watchlistOpen"
        @click="watchlistOpen = !watchlistOpen"
      >
        {{ watchlistOpen ? 'Hide' : 'Manage' }} watchlist
        <Badge
          v-if="watchlistCount > 0"
          variant="accent"
          title="Items, regions and systems on this watchlist"
        >
          {{ watchlistCount }} set
        </Badge>
      </button>

      <div
        v-if="watchlistOpen"
        class="space-y-4"
      >
        <p class="max-w-4xl text-xs text-content-muted">
          Items, assets and contracts matching this watchlist are highlighted while reviewing an
          applicant (and, later, while observing an employee). Saved together with the review stages.
        </p>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <EsiMultiselect
            v-model="form.regions"
            :categories="['region']"
            label="Regions"
            placeholder="Search for a region"
          />
          <EsiMultiselect
            v-model="form.systems"
            :categories="['solar_system']"
            label="Solar systems"
            placeholder="Search for a solar system"
          />
        </div>

        <div>
          <p class="text-sm font-medium text-content-secondary">
            Item types, groups or categories
          </p>
          <Autosuggest
            placeholder="Search for items"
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
      </div>
    </div>

    <div class="space-y-4 border-t border-line pt-4">
      <button
        type="button"
        class="inline-flex items-center gap-2 cursor-pointer rounded-sm text-sm font-medium text-accent hover:text-accent-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        :aria-expanded="scopesOpen"
        @click="scopesOpen = !scopesOpen"
      >
        {{ scopesOpen ? 'Hide' : 'Manage' }} corporation-wide SSO scopes
        <Badge
          v-if="form.selected_scopes.length > 0"
          variant="accent"
          title="ESI scopes characters must grant for this corporation"
        >
          {{ form.selected_scopes.length }} required
        </Badge>
      </button>

      <div
        v-if="scopesOpen"
        class="space-y-4"
      >
        <div class="space-y-1 rounded-md border border-warning-line bg-warning-surface p-3">
          <p class="text-xs font-medium text-warning-content">
            This edits the corporation's SSO requirement, not a posting-only setting.
          </p>
          <p class="text-xs text-warning-content-muted">
            The same record is used by Server Settings &rarr; SSO Setting (superuser only), by member
            compliance and by Observation. Characters must have granted these ESI scopes to be
            compliant for this corporation, so changes here apply to
            <span class="font-medium">every</span> character in it, not only to applicants.
          </p>
          <p class="text-xs text-warning-content-muted">
            Applies to: <span class="font-medium">{{ scopeTypeLabel }}</span>
            <template v-if="posting.required_scopes_type">
              &mdash; kept as configured; only Server Settings &rarr; SSO Setting can change the level.
            </template>
          </p>
        </div>

        <!-- Both pickers copy their props, so without a new key one would write back stale scopes of the other. -->
        <CharacterScopes
          :key="`character ${scopesAsString}`"
          v-model:selected-scopes="form.selected_scopes"
          :scopes="availableScopes.character"
        />
        <CorporationScopes
          :key="`corporation ${scopesAsString}`"
          v-model:selected-scopes="form.selected_scopes"
          :scopes="availableScopes.corporation"
        />
      </div>
    </div>

    <div class="flex items-center justify-between gap-4 border-t border-line pt-4">
      <button
        type="button"
        :disabled="closeForm.processing"
        class="cursor-pointer rounded-sm text-sm font-medium text-danger-content enabled:hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:cursor-not-allowed disabled:opacity-50"
        @click="close"
      >
        Close posting
      </button>
      <Button
        variant="primary"
        :is-inertia-button="false"
        :disabled="form.processing"
        @click="save"
      >
        Save posting
      </Button>
    </div>

    <teleport to="#destination">
      <ModalWithFooter v-model="confirmScopeClearing">
        <template #title>
          Remove the SSO requirement of {{ posting.corporation.name }}?
        </template>
        <template #description>
          Saving with nothing selected deletes the corporation's SSO requirement outright: the
          corporation leaves Observation and member compliance, no scope is asked of its applicants or
          members any more, and the configured level ({{ scopeTypeLabel }}) is lost — adding scopes
          back later starts again from the default level.
        </template>
        <template #buttons>
          <Button
            variant="danger"
            :is-inertia-button="false"
            class="w-full sm:w-auto"
            @click="submit"
          >
            Remove and save
          </Button>
        </template>
      </ModalWithFooter>
    </teleport>
  </div>
</template>

<script setup>
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import { XMarkIcon } from "@heroicons/vue/24/outline";
import EveImage from "@/Shared/EveImage.vue";
import EsiMultiselect from "@/Shared/Components/EsiMultiselect.vue";
import Autosuggest from "@/Shared/Components/Autosuggest.vue";
import Badge from "@/Shared/Layout/Badge.vue";
import Button from "@/Shared/Layout/Button.vue";
import DismissibleButton from "@/Shared/Layout/Buttons/DismissibleButton.vue";
import CharacterScopes from "@/Pages/Configuration/Scopes/CharacterScopes.vue";
import CorporationScopes from "@/Pages/Configuration/Scopes/CorporationScopes.vue";
import ModalWithFooter from "@/Shared/Modals/ModalWithFooter.vue";
import { firstError } from "@/Functions/firstError";

// How far a configured requirement reaches, in the words of Server Settings -> SSO Setting.
const SCOPE_TYPE_LABELS = {
  default: "only the characters in this corporation",
  user: "every character of an account with a character in this corporation",
  global: "every character in this installation",
};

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

const watchlistOpen = ref(false);
const scopesOpen = ref(false);
const confirmScopeClearing = ref(false);

// Surfaced on the (collapsed) toggle so a configured watchlist is visible at a glance.
const watchlistCount = computed(() => form.systems.length + form.regions.length + form.items.length);

// Re-key for the two scope pickers (see the template).
const scopesAsString = computed(() => form.selected_scopes.join(","));

const scopeTypeLabel = computed(
  () => SCOPE_TYPE_LABELS[props.posting.required_scopes_type] ?? "nothing yet — no requirement is configured",
);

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
