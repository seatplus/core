<template>
  <div class="space-y-3">
    <RequiredScopesWarning :dispatch-transfer-object="dispatchTransferObject" />

    <PageHeader :page-title="pageTitle">
      <template #primary>
        <DispatchUpdateButton />
      </template>
      <template #secondary>
        <EntitySelectionButton />
      </template>
    </PageHeader>

    <Deferred :data="['skills', 'skillQueue']">
      <template #fallback>
        <div class="space-y-4">
          <div
            v-for="character_id in character_ids"
            :key="character_id"
            class="space-y-4"
          >
            <div class="border-b border-line pb-4">
              <div class="h-6 w-1/3 rounded bg-surface-strong animate-pulse" />
            </div>
            <div
              data-test="skills-skeleton"
              class="grid grid-cols-1 sm:grid-cols-3 gap-4"
            >
              <div class="bg-surface-raised overflow-hidden shadow-sm dark:ring-1 dark:ring-line rounded-lg divide-y divide-line">
                <div class="px-4 py-5 sm:px-6">
                  <div class="h-4 w-1/2 rounded bg-surface-strong animate-pulse" />
                </div>
                <div class="px-4 py-5 sm:px-6 space-y-3">
                  <div
                    v-for="row in 3"
                    :key="row"
                    class="h-3 w-2/3 rounded bg-surface-strong animate-pulse"
                  />
                </div>
              </div>
              <div class="sm:col-span-2 space-y-4">
                <div
                  v-for="n in 2"
                  :key="n"
                  class="bg-surface-raised overflow-hidden shadow-sm dark:ring-1 dark:ring-line rounded-lg divide-y divide-line"
                >
                  <div class="px-4 py-5 sm:px-6">
                    <div class="h-4 w-1/3 rounded bg-surface-strong animate-pulse" />
                  </div>
                  <div class="px-4 py-5 sm:px-6 space-y-3">
                    <div
                      v-for="row in 3"
                      :key="row"
                      class="h-3 w-2/3 rounded bg-surface-strong animate-pulse"
                    />
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </template>

      <div class="space-y-8">
        <SkillsComponent
          v-for="character_id in character_ids"
          :key="character_id"
          :character-id="character_id"
          :skills="skills[character_id]"
          :skill-queue="skillQueue[character_id]"
        />
      </div>
    </Deferred>
  </div>
</template>

<script setup>
import { Deferred } from "@inertiajs/vue3";
import RequiredScopesWarning from "@/Shared/SidebarLayout/RequiredScopesWarning.vue";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import DispatchUpdateButton from "@/Shared/Components/SlideOver/DispatchUpdateButton.vue";
import EntitySelectionButton from "@/Shared/Components/SlideOver/EntitySelectionButton.vue";
import SkillsComponent from "@/Shared/Components/Skills/SkillsComponent.vue";

defineProps({
    dispatchTransferObject: {
        required: true,
        type: Object
    },
    // eslint-disable-next-line vue/prop-name-casing -- controller-provided Inertia prop; mirrors the PHP payload key
    character_ids: {
        required: true,
        type: Array
    },
    skills: {
        type: Object,
        default: () => ({})
    },
    skillQueue: {
        type: Object,
        default: () => ({})
    }
});

const pageTitle = 'Character Skills'
</script>
