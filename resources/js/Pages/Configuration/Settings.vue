<template>
  <div class="space-y-6">
    <PageHeader page-title="Server Settings" />

    <HorizonStats />
    <Commands />

    <div class="overflow-hidden rounded-lg bg-surface-raised shadow-sm dark:ring-1 dark:ring-line">
      <div class="border-b border-line px-4 pt-5 sm:px-6">
        <div class="flex items-baseline justify-between gap-4">
          <h2 class="text-lg leading-6 font-medium text-content">
            Available Settings
          </h2>
          <span
            v-if="page.props.seatplusVersion"
            class="truncate text-sm text-content-muted"
          >
            Seatplus {{ page.props.seatplusVersion }}
          </span>
        </div>
        <select
          aria-label="Settings"
          class="mt-3 mb-4 block w-full rounded-md border-line-strong focus:border-focus focus:ring-focus sm:hidden"
          :value="activeTab?.route"
          @change="visitTab"
        >
          <option
            v-for="navTab in navTabs"
            :key="navTab.route"
            :value="navTab.route"
          >
            {{ navTab.name }}
          </option>
        </select>
        <nav
          aria-label="Settings"
          class="-mb-px hidden gap-8 sm:flex"
        >
          <Link
            v-for="navTab in navTabs"
            :key="navTab.route"
            :href="navTab.url"
            preserve-scroll
            class="group inline-flex items-center gap-2 border-b-2 px-1 py-4 text-sm leading-5 font-medium focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus"
            :class="navTab === activeTab ? 'border-accent-solid text-accent' : 'border-transparent text-content-muted hover:border-line-strong hover:text-content-secondary'"
            :aria-current="navTab === activeTab ? 'page' : undefined"
          >
            <!-- eslint-disable vue/no-v-html -- server-provided nav icon SVG markup -->
            <svg
              class="h-5 w-5"
              :class="{ 'text-content-subtle group-hover:text-content-muted': navTab !== activeTab }"
              fill="currentColor"
              viewBox="0 0 20 20"
              aria-hidden="true"
              v-html="navTab.logo"
            />
            <!-- eslint-enable vue/no-v-html -->
            {{ navTab.name }}
          </Link>
        </nav>
      </div>
      <slot />
      <div
        v-if="$slots.footer"
        class="border-t border-line px-4 py-4 sm:px-6"
      >
        <slot name="footer" />
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from "vue";
import { Link, router, usePage } from '@inertiajs/vue3'
import Commands from "@/Pages/Configuration/Commands.vue"
import PageHeader from "@/Shared/Layout/PageHeader.vue"
import HorizonStats from "./HorizonStats.vue"

const page = usePage()

const navTabs = computed(() => page.props.settingsNavigation ?? [])

// activeSidebarElement is "server.settings" on every settings page, so only the URL tells the tabs apart.
const activeTab = computed(() => navTabs.value.find(navTab => pathOf(navTab.url) === pathOf(page.url)))

function pathOf(url) {
    return new URL(url, window.location.origin).pathname
}

function visitTab(event) {
    router.visit(navTabs.value[event.target.selectedIndex].url, { preserveScroll: true })
}
</script>
