<template>
  <div class="space-y-6">
    <PageHeader
      :page-title="role.name"
      :breadcrumbs="breadcrumbs"
    >
      <template #secondary>
        <RoleTypeBadge
          class="self-center"
          data-test="role-type"
          :type="role.type"
          :label="role.type_label"
        />
      </template>
      <template
        v-if="canConfigure"
        #primary
      >
        <Button
          variant="danger-secondary"
          @click="confirmDelete = true"
        >
          {{ trans('web::access_control.actions.delete') }}
        </Button>
      </template>
    </PageHeader>

    <div class="border-b border-line">
      <nav
        class="-mb-px flex gap-6"
        aria-label="Tabs"
      >
        <!-- hand-built: TabGroup takes the inactive tabs out of the Tab order -->
        <button
          v-for="tab in tabs"
          :key="tab.key"
          type="button"
          :aria-current="tab.key === activeTab ? 'page' : undefined"
          :class="[
            tab.key === activeTab
              ? 'border-accent text-accent'
              : 'border-transparent text-content-muted hover:border-line-strong hover:text-content-secondary',
            'cursor-pointer whitespace-nowrap border-b-2 px-1 py-3 text-sm font-medium focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus',
          ]"
          @click="activeTab = tab.key"
        >
          {{ tab.label }}
        </button>
      </nav>
    </div>

    <RoleOverviewSection
      v-if="activeTab === 'overview'"
      :role="role"
    />

    <div
      v-else-if="activeTab === 'members'"
      class="space-y-6"
    >
      <RoleApplicationsSection
        v-if="hasApplications"
        :role-id="role.id"
        :applicants="applicants"
      />
      <RoleMembersSection
        :role-id="role.id"
        :members="members"
        :can-add="role.type === 'manual'"
      />
      <RoleModeratorsSection
        v-if="role.capabilities.supports_moderators"
        :role-id="role.id"
        :moderators="moderators"
        :can-manage="canManageModerators"
      />
    </div>

    <RoleConfigSection
      v-else-if="activeTab === 'configure'"
      :role="role"
      :join-methods="joinMethods"
      :available-permissions="availablePermissions"
    />

    <teleport to="#destination">
      <ModalWithFooter v-model="confirmDelete">
        <template #title>
          {{ trans('web::access_control.actions.delete') }}
        </template>
        <template #description>
          {{ trans('web::access_control.delete_confirm', { name: role.name }) }}
        </template>
        <template #buttons>
          <Button
            variant="danger"
            class="w-full sm:w-auto"
            @click="destroy"
          >
            {{ trans('web::access_control.actions.delete') }}
          </Button>
        </template>
      </ModalWithFooter>
    </teleport>
  </div>
</template>

<script setup>
import { computed, ref } from "vue";
import { router } from "@inertiajs/vue3";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import Button from "@/Shared/Layout/Button.vue";
import RoleTypeBadge from "@/Shared/Components/AccessControl/RoleTypeBadge.vue";
import RoleOverviewSection from "@/Shared/Components/AccessControl/RoleOverviewSection.vue";
import RoleApplicationsSection from "@/Shared/Components/AccessControl/RoleApplicationsSection.vue";
import RoleMembersSection from "@/Shared/Components/AccessControl/RoleMembersSection.vue";
import RoleModeratorsSection from "@/Shared/Components/AccessControl/RoleModeratorsSection.vue";
import RoleConfigSection from "@/Shared/Components/AccessControl/RoleConfigSection.vue";
import ModalWithFooter from "@/Shared/Modals/ModalWithFooter.vue";
import { useTranslations } from "@/composables/useTranslations";
import RoleHubIndexController from "@/actions/Seatplus/Web/Http/Controllers/AccessControl/RoleHubIndexController";
import DeleteControlGroupController from "@/actions/Seatplus/Web/Http/Controllers/AccessControl/DeleteControlGroupController";

const props = defineProps({
    role: {
        type: Object,
        required: true,
    },
    initialTab: {
        type: String,
        default: "overview",
    },
    members: {
        type: Array,
        default: () => [],
    },
    applicants: {
        type: Array,
        default: () => [],
    },
    moderators: {
        type: Array,
        default: () => [],
    },
    joinMethods: {
        type: Array,
        default: () => [],
    },
    availablePermissions: {
        type: Array,
        default: () => [],
    },
    canManageMembers: {
        type: Boolean,
        default: false,
    },
    canConfigure: {
        type: Boolean,
        default: false,
    },
    canManageModerators: {
        type: Boolean,
        default: false,
    },
});

const { trans } = useTranslations();

// Applications only exist for the request-to-join method.
const hasApplications = computed(() => props.role.capabilities.self_service === "apply");

const tabs = computed(() => [
    { key: "overview", label: trans("web::access_control.hub.tabs.overview") },
    ...(props.canManageMembers ? [{ key: "members", label: trans("web::access_control.hub.tabs.members") }] : []),
    ...(props.canConfigure ? [{ key: "configure", label: trans("web::access_control.hub.tabs.configure") }] : []),
]);

// Honour the requested tab only when the viewer is allowed to see it, else fall back to overview.
const allowedInitialTab = tabs.value.some((tab) => tab.key === props.initialTab) ? props.initialTab : "overview";
const activeTab = ref(allowedInitialTab);

const confirmDelete = ref(false);

const breadcrumbs = computed(() => [
    { name: trans("web::access_control.hub.title"), route: RoleHubIndexController.url() },
]);

const destroy = () => {
    confirmDelete.value = false;
    router.delete(DeleteControlGroupController.url({ role_id: props.role.id }));
};
</script>
