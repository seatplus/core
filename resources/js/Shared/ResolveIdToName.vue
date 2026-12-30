<template>
  <div ref="unknownIdRef">
    <div 
      v-if="name" 
      :class="tailwindClass"
    >
      {{ name }}
    </div>
  </div>
</template>

<script setup>
import {onMounted, onUnmounted, ref} from "vue";
import { useResolveEntity } from "@/Functions/useResolveEntity";

const props = defineProps({
    id: {
        type: Number,
        required: true
    },
    tailwindClass: {
        type: String,
        required: false,
        default: 'text-sm whitespace-nowrap text-gray-500'
    }
});

const resolveEntity = useResolveEntity();

const isLoading = ref(false)
const isComplete = ref(false)
const name = ref('')
const unknownIdRef = ref(null)


const fetch = async () => {

    if(isLoading.value || isComplete.value)
        return

    isLoading.value = true

    const entity = await resolveEntity(props.id)

    name.value = entity?.name ?? String(props.id)
    isComplete.value = Boolean(entity)
    isLoading.value = false
}

const observer = new IntersectionObserver(function(entries) {
    if(entries[0].isIntersecting === true) {
        if(isComplete.value)
            return

        fetch()
    }
}, { threshold: [1] });

onMounted(() => {
    observer.observe(unknownIdRef.value);
})

onUnmounted(() => {
    observer.disconnect()
})
</script>

<style scoped>

</style>