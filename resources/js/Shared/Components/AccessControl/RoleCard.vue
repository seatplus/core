<template>
  <div class="flex h-full flex-col rounded-lg bg-surface-raised p-4 shadow-sm dark:ring-1 dark:ring-line sm:p-6">
    <div class="flex items-start justify-between gap-3">
      <h3 class="min-w-0 text-base font-semibold text-content wrap-break-word">
        <Link
          :href="detailUrl"
          class="rounded-sm hover:text-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        >
          {{ role.name }}
        </Link>
      </h3>
      <div class="flex shrink-0 items-center gap-2">
        <RoleTypeBadge
          :type="role.type"
          :label="role.type_label"
        />
        <Link
          v-if="canManageMembers"
          :href="gearUrl"
          class="-m-1 rounded-sm p-1 text-content-subtle hover:text-content-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
          :title="gearLabel"
          :aria-label="gearLabel"
        >
          <Cog6ToothIcon
            class="h-5 w-5"
            aria-hidden="true"
          />
        </Link>
      </div>
    </div>

    <p class="mt-2 text-sm text-content-muted">
      {{ role.type_description }}
    </p>

    <div class="mt-4 flex flex-wrap items-center gap-3 text-sm text-content-secondary">
      <span class="tabular-nums">{{ trans_choice('web::access_control.members_count', role.members, { count: role.members }) }}</span>
      <Badge
        v-if="statusLabel"
        :variant="role.my_status === 'pending' ? 'warning' : 'success'"
      >
        {{ statusLabel }}
      </Badge>
    </div>

    <div
      v-if="hasActions"
      class="mt-auto flex flex-wrap gap-3 pt-4"
    >
      <Button
        v-if="role.can_join"
        button-size="small"
        :is-inertia-button="false"
        @click="actions.join(role.id)"
      >
        {{ trans('web::access_control.actions.join') }}
      </Button>
      <Button
        v-if="role.can_apply"
        button-size="small"
        :is-inertia-button="false"
        @click="actions.apply(role.id)"
      >
        {{ trans('web::access_control.actions.apply') }}
      </Button>
      <Button
        v-if="role.can_leave"
        button-size="small"
        :is-inertia-button="false"
        @click="actions.leave(role.id)"
      >
        {{ trans('web::access_control.actions.leave') }}
      </Button>
    </div>
  </div>
</template>

<script setup>
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import { Cog6ToothIcon } from "@heroicons/vue/24/outline";
import Badge from "@/Shared/Layout/Badge.vue";
import Button from "@/Shared/Layout/Button.vue";
import RoleTypeBadge from "./RoleTypeBadge.vue";
import { useRoleActions } from "@/composables/useRoleActions";
import { useTranslations } from "@/composables/useTranslations";
import RoleHubController from "@/actions/Seatplus/Web/Http/Controllers/AccessControl/RoleHubController";

const props = defineProps({
    role: {
        type: Object,
        required: true,
    },
});

const actions = useRoleActions();
const { trans, trans_choice } = useTranslations();

const detailUrl = computed(() => RoleHubController.url({ role_id: props.role.id }));

const gearUrl = computed(() => RoleHubController.url(
    { role_id: props.role.id },
    { query: { tab: props.role.can_edit ? "configure" : "members" } },
));

const gearLabel = computed(() => trans(props.role.can_edit
    ? "web::access_control.actions.configure"
    : "web::access_control.actions.manage_members"));

const canManageMembers = computed(() => props.role.can_moderate || props.role.can_edit);

const hasActions = computed(() =>
    props.role.can_join
    || props.role.can_apply
    || props.role.can_leave);

const statusLabel = computed(() => {
    if (props.role.my_status === "active") {
        return trans("web::access_control.status.active");
    }
    if (props.role.my_status === "pending") {
        return trans("web::access_control.status.pending");
    }
    return null;
});
</script>
