<script setup lang="ts">
import { ChevronDown, ChevronRight, Folder, FolderOpen } from '@lucide/vue';
import { t } from '@/lib/i18n';

/**
 * Gruppe im Navigator für Datenbanken bzw. Schemas mit gemeinsamem Namensanfang (wie phpMyAdmin): Ordner mit dem
 * Anfang und der Anzahl, darunter eingerückt die Namen der Gruppe, solange sie aufgeklappt ist.
 */
defineProps<{
    label: string;
    count: number;
    open: boolean;
}>();

const emit = defineEmits<{ toggle: [] }>();
</script>

<template>
    <div>
        <button
            type="button"
            class="flex w-full min-w-0 items-center gap-2 rounded-md px-2 py-1.5 text-left outline-none hover:bg-background focus-visible:ring-2 focus-visible:ring-ring"
            :aria-expanded="open"
            :aria-label="`${label} (${count})`"
            :title="open ? t('Zuklappen') : t('Aufklappen')"
            @click="emit('toggle')"
        >
            <component
                :is="open ? ChevronDown : ChevronRight"
                class="size-3.5 shrink-0 text-text-secondary"
            />
            <component
                :is="open ? FolderOpen : Folder"
                class="size-4 shrink-0 text-text-secondary"
            />
            <span class="truncate">{{ label }}</span>
            <span
                class="ml-auto shrink-0 text-xs text-muted-foreground tabular-nums"
                >{{ count }}</span
            >
        </button>
        <div v-if="open" class="pl-3">
            <slot />
        </div>
    </div>
</template>
