<template>
  <div class="flex items-center gap-3">
    <button
      type="button"
      class="shrink-0 inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-500 focus:outline-hidden focus:border-indigo-700 focus:ring-indigo active:bg-indigo-700 transition ease-in-out duration-150"
      @click="clearCache"
    >
      Clear Cache
    </button>
    <p class="text-sm text-gray-500">
      Full reset: removes all caches, waiting jobs, locks and Horizon data.
    </p>
  </div>
</template>

<script setup>
import { router } from "@inertiajs/vue3";
import { clear } from "@/actions/Seatplus/Web/Http/Controllers/Configuration/CommandsController";

function clearCache() {
    router.post(clear.url()).
    catch(function (error) {
        console.log(error)
    })
}
</script>

<style scoped>

</style>
