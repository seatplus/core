<template>
  <div class="space-y-8">
    <PageHeader :page-title="trans('web::access_control.hub.title')">
      <template
        v-if="canCreate"
        #primary
      >
        <Button
          as="a"
          :href="createUrl"
          variant="primary"
        >
          {{ trans('web::access_control.actions.create') }}
        </Button>
      </template>
    </PageHeader>

    <section class="space-y-3">
      <SectionHeading size="medium">
        {{ trans('web::access_control.discover.my_groups') }}
      </SectionHeading>
      <ul
        v-if="myGroups.length"
        class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3"
      >
        <li
          v-for="role in myGroups"
          :key="role.id"
        >
          <RoleCard :role="role" />
        </li>
      </ul>
      <Card
        v-else
        :padded="false"
      >
        <EmptyState :title="trans('web::access_control.discover.no_groups')" />
      </Card>
    </section>

    <section
      v-if="allGroups.length"
      class="space-y-3"
    >
      <SectionHeading size="medium">
        {{ trans('web::access_control.discover.all_groups') }}
      </SectionHeading>
      <ul class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
        <li
          v-for="role in allGroups"
          :key="role.id"
        >
          <RoleCard :role="role" />
        </li>
      </ul>
    </section>

    <section
      v-if="availableGroups.length"
      class="space-y-3"
    >
      <SectionHeading size="medium">
        {{ trans('web::access_control.discover.available') }}
      </SectionHeading>
      <ul class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
        <li
          v-for="role in availableGroups"
          :key="role.id"
        >
          <RoleCard :role="role" />
        </li>
      </ul>
    </section>
  </div>
</template>

<script setup>
import { computed } from "vue";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import Button from "@/Shared/Layout/Button.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import RoleCard from "@/Shared/Components/AccessControl/RoleCard.vue";
import { useTranslations } from "@/composables/useTranslations";
import { create as createGroupRoute } from "@/actions/Seatplus/Web/Http/Controllers/AccessControl/CreateControlGroupController";

defineProps({
    myGroups: {
        type: Array,
        default: () => [],
    },
    availableGroups: {
        type: Array,
        default: () => [],
    },
    allGroups: {
        type: Array,
        default: () => [],
    },
    canCreate: {
        type: Boolean,
        default: false,
    },
    canManage: {
        type: Boolean,
        default: false,
    },
});

const { trans } = useTranslations();

const createUrl = computed(() => createGroupRoute.url());
</script>
