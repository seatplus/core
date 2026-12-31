<template>
  <Settings>
    <AppHead :app-title="trans('Users')" />
    <ul class="divide-y divide-line">
      <li class="px-4 py-4 sm:px-6">
        <TextField
          id="search_field"
          v-model="search"
          type="search"
          name="search"
          :label="trans('Search')"
          hide-label
          :placeholder="trans('Search')"
          :icon="MagnifyingGlassIcon"
        />
      </li>

      <UserListElement
        v-for="user in users.data"
        :key="user.id"
        :user="user"
      />
      <li v-if="users.data.length === 0">
        <EmptyState :title="trans('No users found.')" />
      </li>
    </ul>

    <template #footer>
      <pagination :collection="users" />
    </template>
  </Settings>
</template>

<script setup>
import { ref, watch } from "vue";
import { router } from '@inertiajs/vue3'
import { MagnifyingGlassIcon } from "@heroicons/vue/20/solid";
import Pagination from "@/Shared/Pagination.vue"
import Settings from "./Settings.vue"
import TextField from "@/Shared/Layout/Forms/TextField.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import UserListElement from "./UserListElement.vue";
import AppHead from "@/Shared/AppHead.vue";
import { useTranslations } from "@/composables/useTranslations";

defineProps({
    users: {
        type: Object,
        required: true
    }
});

const { trans } = useTranslations()

function getSearchParams() {
    return new URLSearchParams(window.location.search).get('search_param') ?? ''
}

const search = ref(getSearchParams())

watch(search, () => {
    const params = new URLSearchParams(window.location.search)

    if(params.has('search_param') && search.value === '')
        params.delete('search_param')

    if(search.value)
        params.set('search_param', search.value)

    params.set('page', '1')

    router.visit(`${window.location.pathname}?${params.toString()}`, {
        preserveScroll: true,
        preserveState: true,
        only: ['users'],
    })
})
</script>
