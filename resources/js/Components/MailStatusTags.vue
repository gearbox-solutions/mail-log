<script setup lang="ts">
import { Tag } from "primevue";
import { computed, PropType } from "vue";
import Mail from "@/Types/Mail";

const props = defineProps({
    mail: {
        type: Object as PropType<Pick<Mail, "status" | "trapped_recipients" | "trap_redirected_to">>,
        required: true,
    },
    showSent: {
        type: Boolean,
        default: true,
    },
});

const statusSeverity = computed(() => {
    switch (props.mail.status) {
        case "sent":
            return "success";
        case "pending":
            return "secondary";
        case "trapped":
            return "warn";
        default:
            return "danger";
    }
});

const trapTag = computed(() => {
    if (props.mail.status === "trapped" || !props.mail.trapped_recipients?.length) {
        return null;
    }

    return props.mail.trap_redirected_to ? "redirected" : "partially trapped";
});
</script>

<template>
    <div class="flex items-center gap-x-1">
        <Tag
            v-if="trapTag"
            severity="warn"
            :value="trapTag"
            rounded
        />
        <Tag
            v-if="showSent || mail.status !== 'sent'"
            :severity="statusSeverity"
            :value="mail.status"
            rounded
        />
    </div>
</template>
