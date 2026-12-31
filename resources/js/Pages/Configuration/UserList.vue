<template>
  <Settings>
    <AppHead app-title="Users" />
    <ul class="divide-y divide-line">
      <li class="px-4 py-4 sm:px-6">
        <label
          for="search_field"
          class="sr-only"
        >Search</label>
        <div class="relative">
          <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
            <MagnifyingGlassIcon
              class="h-5 w-5 text-content-subtle"
              aria-hidden="true"
            />
          </div>
          <input
            id="search_field"
            v-model="search"
            class="block w-full rounded-md border-line-strong pl-10 placeholder:text-content-muted focus:border-focus focus:ring-focus sm:text-sm"
            placeholder="Search"
            type="search"
            name="search"
          >
        </div>
      </li>

      <UserListElement
        v-for="user in users.data"
        :key="user.id"
        :user="user"
      />
      <li
        v-if="users.data.length === 0"
        class="px-4 py-4 text-sm text-content-muted sm:px-6"
      >
        No users found.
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
import UserListElement from "./UserListElement.vue";
import AppHead from "@/Shared/AppHead.vue";

defineProps({
    users: {
        type: Object,
        required: true
    }
});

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
