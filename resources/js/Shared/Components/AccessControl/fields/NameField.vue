<template>
  <TextField
    :id="id"
    v-model="model"
    :label="trans('web::access_control.fields.name')"
    :error="error"
    @keyup.enter="emit('enter')"
  />
</template>

<script setup>
import TextField from "@/Shared/Layout/Forms/TextField.vue";
import { useTranslations } from "@/composables/useTranslations";

const model = defineModel({ type: String, default: "" });

defineProps({
    error: { type: [String, Array], default: "" },
    id: { type: String, default: "role-name" },
});

const emit = defineEmits(["enter"]);

const { trans } = useTranslations();
</script>
