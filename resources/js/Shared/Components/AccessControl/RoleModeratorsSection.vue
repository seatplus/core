<template>
  <CardWithHeader
    as="section"
    :clip="false"
  >
    <template #header>
      <SectionHeading size="medium">
        {{ trans('web::access_control.sections.moderators') }}
      </SectionHeading>

      <div
        v-if="canManage"
        class="mt-3"
      >
        <UserPicker @select="(userId) => actions.addModerator(roleId, userId)" />
      </div>
    </template>

    <ul
      v-if="moderators.length"
      class="divide-y divide-line"
    >
      <MemberRow
        v-for="moderator in moderators"
        :key="moderator.user_id"
        :member="moderator"
      >
        <Button
          v-if="canManage"
          variant="danger-secondary"
          button-size="small"
          @click="actions.removeModerator(roleId, moderator.user_id)"
        >
          {{ trans('web::access_control.actions.remove_moderator') }}
        </Button>
      </MemberRow>
    </ul>
    <EmptyState
      v-else
      :title="trans('web::access_control.moderate.no_moderators')"
    />
  </CardWithHeader>
</template>

<script setup>
import Button from "@/Shared/Layout/Button.vue";
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import MemberRow from "./MemberRow.vue";
import UserPicker from "./UserPicker.vue";
import { useRoleActions } from "@/composables/useRoleActions";
import { useTranslations } from "@/composables/useTranslations";

defineProps({
    roleId: {
        type: Number,
        required: true,
    },
    moderators: {
        type: Array,
        default: () => [],
    },
    canManage: {
        type: Boolean,
        default: false,
    },
});

const actions = useRoleActions();
const { trans } = useTranslations();
</script>
