<template>
  <div class="space-y-6">
    <Card>
      <p class="text-sm text-content-muted">
        {{ role.type_description }}
      </p>

      <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
        <span class="text-sm font-medium text-content">
          {{ statusLabel }}
        </span>
        <Button
          v-if="role.can_join"
          variant="primary"
          button-size="small"
          @click="actions.join(role.id)"
        >
          {{ trans('web::access_control.actions.join') }}
        </Button>
        <Button
          v-if="role.can_apply"
          variant="primary"
          button-size="small"
          @click="actions.apply(role.id)"
        >
          {{ trans('web::access_control.actions.apply') }}
        </Button>
        <Button
          v-if="role.can_leave"
          button-size="small"
          @click="actions.leave(role.id)"
        >
          {{ trans('web::access_control.actions.leave') }}
        </Button>
      </div>
    </Card>

    <EntitySummary
      v-if="role.capabilities?.uses_eligibility"
      :title="trans('web::access_control.eligibility.label')"
      :help="trans('web::access_control.eligibility.help')"
      :entities="role.eligibility?.anyone ? [] : (role.eligibility?.entities ?? [])"
      :empty="role.eligibility?.anyone
        ? trans('web::access_control.eligibility.everyone')
        : trans('web::access_control.eligibility.none')"
      :emphasize-empty="role.eligibility?.anyone ?? false"
    />

    <Card>
      <SectionHeading
        size="medium"
        :description="trans('web::access_control.applies_to.help')"
      >
        {{ trans('web::access_control.applies_to.label') }}
      </SectionHeading>

      <p
        v-if="role.applies_to?.everything"
        class="mt-3 text-sm font-medium text-content"
      >
        {{ trans('web::access_control.applies_to.everything') }}
      </p>
      <template v-else>
        <AppliesToGroup
          :label="trans('web::access_control.applies_to.mode.only_these')"
          :entities="role.applies_to?.allowed ?? []"
        />
        <AppliesToGroup
          :label="trans('web::access_control.applies_to.mode.everyone_except')"
          :entities="role.applies_to?.inverse ?? []"
          variant="warning"
        />
        <AppliesToGroup
          :label="trans('web::access_control.applies_to.exclude')"
          :entities="role.applies_to?.excluded ?? []"
          variant="danger"
        />
        <p
          v-if="! hasAnyAppliesTo"
          class="mt-3 text-sm text-content-muted"
        >
          {{ trans('web::access_control.applies_to.none') }}
        </p>
      </template>
    </Card>

    <Card v-if="role.permissions?.length">
      <SectionHeading size="medium">
        {{ trans('web::access_control.sections.permissions') }}
      </SectionHeading>
      <div class="mt-3 flex flex-wrap gap-2">
        <Badge
          v-for="permission in role.permissions"
          :key="permission"
        >
          {{ permission }}
        </Badge>
      </div>
    </Card>
  </div>
</template>

<script setup>
import { computed } from "vue";
import Badge from "@/Shared/Layout/Badge.vue";
import Button from "@/Shared/Layout/Button.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import EntitySummary from "./EntitySummary.vue";
import AppliesToGroup from "./AppliesToGroup.vue";
import { useRoleActions } from "@/composables/useRoleActions";
import { useTranslations } from "@/composables/useTranslations";

const props = defineProps({
    role: {
        type: Object,
        required: true,
    },
});

const actions = useRoleActions();
const { trans } = useTranslations();

const hasAnyAppliesTo = computed(() => Boolean(
    props.role.applies_to?.allowed?.length
    || props.role.applies_to?.inverse?.length
    || props.role.applies_to?.excluded?.length,
));

const statusLabel = computed(() => {
    if (props.role.my_status === "active") {
        return trans("web::access_control.status.active");
    }
    if (props.role.my_status === "pending") {
        return trans("web::access_control.status.pending");
    }
    return trans("web::access_control.status.none");
});
</script>
