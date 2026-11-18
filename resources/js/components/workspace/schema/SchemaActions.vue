<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ChevronDown,
    DatabaseZap,
    FilePlus2,
    Languages,
    Lock,
    Plus,
    Trash2,
} from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import Notice from '@/components/Notice.vue';
import ChangeDialog from '@/components/workspace/schema/ChangeDialog.vue';
import DropDialog from '@/components/workspace/schema/DropDialog.vue';
import DatabaseCharsetDialog from '@/components/workspace/schema/DatabaseCharsetDialog.vue';
import OperationsMenuItems from '@/components/workspace/schema/OperationsMenuItems.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useSchemaChange } from '@/composables/useSchemaChange';
import { getJson } from '@/lib/api';
import { t } from '@/lib/i18n';
import { structureBlock } from '@/lib/workspace';
import { databaseField, newTableHref, schemaUrls } from '@/lib/schema';
import { create as newConnection } from '@/routes/connections';
import type { SchemaPayload, Workspace } from '@/types';

/**
 * Oben auf der Schema-Seite (S-02, S-05): «Tabelle anlegen» und ein Menü, um eine Datenbank (MySQL, MariaDB) bzw. ein
 * Schema (PostgreSQL) anzulegen oder das gezeigte zu löschen (DropDialog, wie im Navigator); bei SQLite eine neue Datei
 * in einem erlaubten Ordner. Löschen nur mit dem eingetippten Namen. Ohne Recht «schreiben» oder bei Schreibschutz sind
 * diese Einträge gesperrt, mit Grund; Exportieren, Importieren, Sichern und Wartung (O-10) bleiben erreichbar — ihre
 * Seiten prüfen selbst, was das Konto darf.
 */
const props = defineProps<{
    workspace: Workspace;
}>();

const isSqlite = computed(() => props.workspace.connection.driver === 'sqlite');
const isSchema = computed(() => props.workspace.schemaKind === 'schema');
const open = ref(false);
/** Löschen des gezeigten Schemas bzw. der gezeigten Datenbank — eigener Dialog, wie im Navigator. */
const dropOpen = ref(false);
/** Zeichensatz und Sortierung der gezeigten Datenbank (S-12) — nur MySQL und MariaDB. */
const charsetOpen = ref(false);
const hasCharset = computed(() =>
    ['mysql', 'mariadb'].includes(props.workspace.connection.driver),
);
const name = ref('');
const folder = ref('');
const file = ref('');
const folders = ref<string[]>([]);
const urls = computed(() => schemaUrls(props.workspace));

const change = useSchemaChange({
    previewUrl: () => urls.value.preview,
    applyUrl: () => urls.value.apply,
    payload: (): SchemaPayload => {
        if (isSqlite.value) {
            return {
                operation: 'create',
                folder: folder.value,
                file: file.value.trim(),
            };
        }

        return {
            operation: 'create',
            name: name.value.trim(),
            ...databaseField(props.workspace),
        };
    },
});
const { plan, loading, failure, errors, message, processing } = change;

const blocked = computed(() => structureBlock(props.workspace.connection));
/**
 * MySQL und MariaDB über eine Verbindung mit festem Datenbanknamen: Datenbanken anlegen und löschen lehnt der Server
 * ab (S-05) — die Einträge sind darum vorab gesperrt, mit dem Grund im Eintrag.
 */
const fixedDatabase = computed(
    () =>
        props.workspace.databaseFixed &&
        ['mysql', 'mariadb'].includes(props.workspace.connection.driver),
);
const createBlocked = computed(
    () =>
        blocked.value ??
        (fixedDatabase.value
            ? t(
                  'Die Verbindung ist auf eine Datenbank festgelegt — neue Datenbanken legen Sie über eine Verbindung ohne festen Datenbanknamen an.',
              )
            : null),
);
const dropSchemaBlocked = computed(
    () =>
        blocked.value ??
        (fixedDatabase.value
            ? t(
                  'Die Verbindung ist auf diese Datenbank eingestellt — löschen Sie sie über eine Verbindung ohne festen Datenbanknamen.',
              )
            : null),
);

async function startCreate(): Promise<void> {
    name.value = '';
    file.value = '';
    change.reset();
    open.value = true;

    if (isSqlite.value) {
        const response = await getJson<{ folders: string[] }>(
            urls.value.folders,
        ).catch(() => ({ folders: [] }));
        folders.value = response.folders;
        folder.value = response.folders[0] ?? '';
    }
}

watchDebounced(
    [name, folder, file],
    () => {
        if (!open.value) {
            return;
        }

        if ((isSqlite.value ? file.value : name.value).trim() === '') {
            change.reset();

            return;
        }

        void change.refresh();
    },
    { debounce: 350 },
);

const dialog = computed(() => {
    if (isSqlite.value) {
        return { title: t('Neue SQLite-Datei'), apply: t('Datei anlegen') };
    }

    return isSchema.value
        ? { title: t('Schema anlegen'), apply: t('Schema anlegen') }
        : { title: t('Datenbank anlegen'), apply: t('Datenbank anlegen') };
});

function apply(confirmation: {
    confirmName: string;
    confirmation: string;
}): void {
    change.apply(confirmation, () => {
        open.value = false;
    });
}

// Nach dem Anlegen einer SQLite-Datei: der Weg zur neuen Verbindung.
const page = usePage();
const createdFile = ref<string | null>(null);
watch(
    () => (page.flash as { sqliteFile?: string } | undefined)?.sqliteFile,
    (value) => {
        if (value) {
            createdFile.value = value;
        }
    },
    { immediate: true },
);
</script>

<template>
    <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <template v-if="workspace.schema">
                <Button v-if="!blocked" as-child size="sm">
                    <Link :href="newTableHref(workspace, workspace.schema)">
                        <Plus />{{ t('Tabelle anlegen') }}
                    </Link>
                </Button>
                <Button v-else size="sm" disabled :title="blocked">
                    <Plus />{{ t('Tabelle anlegen') }}
                </Button>
            </template>

            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button variant="outline" size="sm">
                        {{
                            isSqlite
                                ? t('Datei')
                                : isSchema
                                  ? t('Schema')
                                  : t('Datenbank')
                        }}<ChevronDown />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" class="w-72">
                    <DropdownMenuItem
                        v-if="isSqlite"
                        :disabled="!!blocked"
                        @select="startCreate"
                    >
                        <FilePlus2 />{{ t('Neue SQLite-Datei …') }}
                    </DropdownMenuItem>
                    <template v-else>
                        <DropdownMenuItem
                            :disabled="!!createBlocked"
                            @select="startCreate"
                        >
                            <DatabaseZap />
                            <span class="flex min-w-0 flex-col">
                                <span>{{
                                    isSchema
                                        ? t('Schema anlegen …')
                                        : t('Datenbank anlegen …')
                                }}</span>
                                <span
                                    v-if="createBlocked && !blocked"
                                    class="text-xs text-muted-foreground"
                                    >{{ createBlocked }}</span
                                >
                            </span>
                        </DropdownMenuItem>
                    </template>
                    <template v-if="workspace.schema">
                        <DropdownMenuItem
                            v-if="hasCharset"
                            :disabled="!!blocked"
                            @select="charsetOpen = true"
                        >
                            <Languages />{{ t('Zeichensatz und Sortierung …') }}
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <OperationsMenuItems
                            :workspace="workspace"
                            :schema="workspace.schema"
                        />
                        <template v-if="!isSqlite">
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                variant="destructive"
                                :disabled="!!dropSchemaBlocked"
                                @select="dropOpen = true"
                            >
                                <Trash2 />
                                <span class="flex min-w-0 flex-col">
                                    <span>{{
                                        t(':name löschen …', {
                                            name: workspace.schema,
                                        })
                                    }}</span>
                                    <span
                                        v-if="dropSchemaBlocked && !blocked"
                                        class="text-xs text-muted-foreground"
                                        >{{ dropSchemaBlocked }}</span
                                    >
                                </span>
                            </DropdownMenuItem>
                        </template>
                    </template>
                </DropdownMenuContent>
            </DropdownMenu>

            <span
                v-if="blocked"
                class="inline-flex items-center gap-1.5 text-[13px] text-text-secondary"
            >
                <Lock class="size-3.5" />{{ blocked }}
            </span>
        </div>

        <Notice v-if="createdFile" variant="success">
            {{ t('Neue Datei: :file', { file: createdFile }) }}
            <Link :href="newConnection.url()" class="font-medium underline">{{
                t('Als Verbindung anlegen')
            }}</Link>
        </Notice>

        <ChangeDialog
            v-model:open="open"
            :title="dialog.title"
            :plan="plan"
            :loading="loading"
            :error="message"
            :failure="failure"
            :connection-name="
                workspace.connection.environment === 'production'
                    ? workspace.connection.name
                    : null
            "
            :apply-label="dialog.apply"
            :processing="processing"
            :errors="errors"
            @apply="apply"
        >
            <template v-if="isSqlite">
                <div class="flex flex-col gap-1.5">
                    <label
                        for="sqlite-ordner"
                        class="text-[13px] font-medium"
                        >{{ t('Ordner') }}</label
                    >
                    <select
                        id="sqlite-ordner"
                        v-model="folder"
                        class="h-9 rounded-md border bg-background px-2.5 font-mono text-sm outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    >
                        <option
                            v-for="path in folders"
                            :key="path"
                            :value="path"
                        >
                            {{ path }}
                        </option>
                    </select>
                    <InputError
                        :message="
                            errors.folder ??
                            (folders.length
                                ? undefined
                                : t(
                                      'Kein erlaubter Ordner ist beschreibbar (PHPDBADMIN_SQLITE_PATHS).',
                                  ))
                        "
                    />
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="sqlite-datei" class="text-[13px] font-medium">{{
                        t('Dateiname')
                    }}</label>
                    <Input
                        id="sqlite-datei"
                        v-model="file"
                        placeholder="neu.sqlite"
                        autocomplete="off"
                        spellcheck="false"
                        class="font-mono"
                        :aria-invalid="errors.file ? true : undefined"
                    />
                    <InputError :message="errors.file" />
                </div>
            </template>
            <div v-else class="flex flex-col gap-1.5">
                <label for="schema-name" class="text-[13px] font-medium">{{
                    t('Name')
                }}</label>
                <Input
                    id="schema-name"
                    v-model="name"
                    autocomplete="off"
                    spellcheck="false"
                    class="font-mono"
                    :aria-invalid="errors.name ? true : undefined"
                />
                <InputError :message="errors.name" />
            </div>
        </ChangeDialog>

        <DropDialog
            v-if="workspace.schema"
            v-model:open="dropOpen"
            :workspace="workspace"
            :name="workspace.schema"
            scope="schema"
        />
        <DatabaseCharsetDialog
            v-if="workspace.schema && hasCharset"
            v-model:open="charsetOpen"
            :workspace="workspace"
            :schema="workspace.schema"
        />
    </div>
</template>
