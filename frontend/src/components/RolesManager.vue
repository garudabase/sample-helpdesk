<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { AlertCircle, CheckCircle2, Pencil, Plus, Shield } from '@lucide/vue';
import Alert from './ui/Alert.vue';
import Badge from './ui/Badge.vue';
import Button from './ui/Button.vue';
import Card from './ui/Card.vue';
import Dialog from './ui/Dialog.vue';
import Input from './ui/Input.vue';
import Skeleton from './ui/Skeleton.vue';

interface RoleItem {
  id: string;
  name: string;
  description: string;
  is_system: boolean;
  permissions: string[];
}

interface PermissionItem {
  code: string;
  description: string;
}

const props = defineProps<{
  labels: {
    rolesTitle: string;
    createRole: string;
    roleName: string;
    roleDesc: string;
    roleCreatedOk: string;
  };
}>();

const roles = ref<RoleItem[]>([]);
const availablePermissions = ref<PermissionItem[]>([]);
const loading = ref(true);
const errorMsg = ref('');
const successMsg = ref('');

const name = ref('');
const description = ref('');
const selectedPermissions = ref<string[]>([]);
const creating = ref(false);

const editingRole = ref<RoleItem | null>(null);
const editPermissions = ref<string[]>([]);
const savingEdit = ref(false);

function togglePerm(list: string[], code: string) {
  const idx = list.indexOf(code);
  if (idx >= 0) {
    list.splice(idx, 1);
  } else {
    list.push(code);
  }
}

async function loadRoles() {
  loading.value = true;
  errorMsg.value = '';
  try {
    const res = await fetch('/api/roles');
    if (res.status === 401) {
      window.location.href = '/login';
      return;
    }
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Access denied (${res.status})`;
      return;
    }
    const data = (await res.json()) as {
      roles?: RoleItem[];
      available_permissions?: PermissionItem[];
    };
    roles.value = data.roles ?? [];
    availablePermissions.value = data.available_permissions ?? [];
  } finally {
    loading.value = false;
  }
}

async function createRole() {
  creating.value = true;
  errorMsg.value = '';
  successMsg.value = '';
  try {
    const res = await fetch('/api/roles', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        name: name.value,
        description: description.value,
        permissions: selectedPermissions.value,
      }),
    });
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Failed (${res.status})`;
      return;
    }
    successMsg.value = props.labels.roleCreatedOk;
    name.value = '';
    description.value = '';
    selectedPermissions.value = [];
    await loadRoles();
  } finally {
    creating.value = false;
  }
}

function openEditModal(role: RoleItem) {
  editingRole.value = role;
  editPermissions.value = [...role.permissions];
}

async function saveRolePermissions() {
  if (!editingRole.value) return;
  savingEdit.value = true;
  errorMsg.value = '';
  successMsg.value = '';
  try {
    const res = await fetch(`/api/roles/${encodeURIComponent(editingRole.value.id)}/permissions`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ permissions: editPermissions.value }),
    });
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Failed (${res.status})`;
      return;
    }
    successMsg.value = `Updated permissions for ${editingRole.value.name}.`;
    editingRole.value = null;
    await loadRoles();
  } finally {
    savingEdit.value = false;
  }
}

onMounted(loadRoles);
</script>

<template>
  <div class="space-y-6">
    <Card class="p-4 sm:p-6">
      <div class="mb-4 flex items-center gap-2.5">
        <Plus class="h-5 w-5 text-primary" />
        <div>
          <h2 class="text-lg font-semibold">{{ labels.createRole }}</h2>
          <p class="text-xs text-muted-foreground">
            Role names are automatically normalized with <code>ROLE_</code> prefix (e.g. <code>SUPPORT_LEAD</code>).
          </p>
        </div>
      </div>

      <Alert v-if="errorMsg" variant="destructive" class="mb-4">
        <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
        <span>{{ errorMsg }}</span>
      </Alert>

      <Alert v-if="successMsg" variant="success" class="mb-4">
        <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
        <span>{{ successMsg }}</span>
      </Alert>

      <form class="space-y-4" @submit.prevent="createRole">
        <div class="grid gap-3 sm:grid-cols-2">
          <Input v-model="name" type="text" required :placeholder="`${labels.roleName} (e.g. ROLE_AUDITOR)`" />
          <Input v-model="description" type="text" :placeholder="labels.roleDesc" />
        </div>

        <div v-if="availablePermissions.length > 0" class="space-y-2">
          <div class="text-xs font-medium text-muted-foreground">
            Assign Permissions ({{ selectedPermissions.length }} selected)
          </div>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="perm in availablePermissions"
              :key="perm.code"
              type="button"
              :title="perm.description"
              :class="[
                'cursor-pointer rounded-full border px-3 py-1 text-xs font-medium transition-colors',
                selectedPermissions.includes(perm.code)
                  ? 'border-primary bg-primary/15 text-primary'
                  : 'border-border bg-secondary/40 text-muted-foreground hover:text-foreground',
              ]"
              @click="togglePerm(selectedPermissions, perm.code)"
            >
              {{ perm.code }}
            </button>
          </div>
        </div>

        <Button type="submit" :disabled="creating">{{ creating ? '...' : labels.createRole }}</Button>
      </form>
    </Card>

    <Card class="p-4 sm:p-6">
      <div class="mb-4 flex items-center gap-2.5">
        <Shield class="h-5 w-5 text-primary" />
        <h2 class="text-lg font-semibold">{{ labels.rolesTitle }}</h2>
      </div>

      <div v-if="loading" class="space-y-3">
        <Skeleton class="h-16 w-full" />
        <Skeleton class="h-16 w-full" />
      </div>

      <div v-else class="space-y-3">
        <div
          v-for="r in roles"
          :key="r.id"
          class="rounded-lg border border-border bg-background/60 p-4 space-y-3"
        >
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
              <div class="flex items-center gap-2">
                <span class="font-semibold text-foreground">{{ r.name }}</span>
                <Badge v-if="r.is_system" variant="default">System</Badge>
              </div>
              <p class="text-xs text-muted-foreground">{{ r.description || '—' }}</p>
            </div>
            <Button
              v-if="r.name !== 'ROLE_SUPER_ADMIN'"
              variant="outline"
              size="sm"
              type="button"
              @click="openEditModal(r)"
            >
              <Pencil class="h-3.5 w-3.5" />
              Edit Permissions
            </Button>
          </div>
          <div v-if="r.permissions.length > 0" class="flex flex-wrap gap-1.5">
            <Badge v-for="perm in r.permissions" :key="perm" variant="secondary">{{ perm }}</Badge>
          </div>
          <div v-else class="text-xs text-muted-foreground">No explicit permissions assigned.</div>
        </div>
      </div>
    </Card>

    <Dialog
      :open="Boolean(editingRole)"
      :title="`Edit Permissions — ${editingRole?.name ?? ''}`"
      description="Toggle granular permissions for this role."
      @update:open="(v) => { if (!v) editingRole = null; }"
    >
      <div class="space-y-4">
        <div class="flex flex-wrap gap-2">
          <button
            v-for="perm in availablePermissions"
            :key="perm.code"
            type="button"
            :class="[
              'cursor-pointer rounded-full border px-3 py-1 text-xs font-medium transition-colors',
              editPermissions.includes(perm.code)
                ? 'border-primary bg-primary/15 text-primary'
                : 'border-border bg-secondary/40 text-muted-foreground hover:text-foreground',
            ]"
            @click="togglePerm(editPermissions, perm.code)"
          >
            {{ perm.code }}
          </button>
        </div>
        <div class="flex justify-end gap-2">
          <Button variant="outline" size="sm" type="button" @click="editingRole = null">Cancel</Button>
          <Button size="sm" type="button" :disabled="savingEdit" @click="saveRolePermissions">
            {{ savingEdit ? 'Saving...' : 'Save Permissions' }}
          </Button>
        </div>
      </div>
    </Dialog>
  </div>
</template>
