<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { AlertCircle, CheckCircle2, KeyRound, Search, ShieldOff, Users } from '@lucide/vue';
import Alert from './ui/Alert.vue';
import Badge from './ui/Badge.vue';
import Button from './ui/Button.vue';
import Card from './ui/Card.vue';
import Dialog from './ui/Dialog.vue';
import Input from './ui/Input.vue';
import Skeleton from './ui/Skeleton.vue';

interface AdminUserItem {
  id: string;
  email: string;
  full_name: string | null;
  status: string;
  mfa_enabled: boolean;
  email_verified: boolean;
  roles: string[];
}

const props = defineProps<{
  labels: {
    usersTitle: string;
    resetMfa: string;
    forcePasswordReset: string;
    resetMfaConfirm: string;
    forceResetConfirm: string;
    actionSuccess: string;
    cancel: string;
    confirm: string;
    prev: string;
    next: string;
  };
}>();

const users = ref<AdminUserItem[]>([]);
const page = ref(1);
const totalPages = ref(1);
const loading = ref(true);
const acting = ref(false);
const errorMsg = ref('');
const successMsg = ref('');
const modalOpen = ref(false);
const pendingAction = ref<{ user: AdminUserItem; type: 'reset-mfa' | 'force-password-reset' } | null>(null);
const searchQuery = ref('');

const filteredUsers = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return users.value;
  return users.value.filter(
    (u) =>
      u.email.toLowerCase().includes(q) ||
      (u.full_name && u.full_name.toLowerCase().includes(q)) ||
      u.roles.some((r) => r.toLowerCase().includes(q)),
  );
});

async function loadUsers(targetPage: number) {
  loading.value = true;
  errorMsg.value = '';
  try {
    const res = await fetch(`/api/admin/users?page=${targetPage}&per_page=20`);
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
      users?: AdminUserItem[];
      meta?: { page: number; total_pages: number };
    };
    users.value = data.users ?? [];
    page.value = data.meta?.page ?? 1;
    totalPages.value = data.meta?.total_pages ?? 1;
  } finally {
    loading.value = false;
  }
}

function askAction(user: AdminUserItem, type: 'reset-mfa' | 'force-password-reset') {
  pendingAction.value = { user, type };
  modalOpen.value = true;
}

async function runAction() {
  if (!pendingAction.value) return;
  acting.value = true;
  errorMsg.value = '';
  successMsg.value = '';

  try {
    const { user, type } = pendingAction.value;
    const res = await fetch(`/api/admin/users/${encodeURIComponent(user.id)}/${type}`, { method: 'POST' });
    modalOpen.value = false;
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Failed (${res.status})`;
      return;
    }
    successMsg.value = props.labels.actionSuccess;
    await loadUsers(page.value);
  } finally {
    acting.value = false;
  }
}

onMounted(() => loadUsers(1));
</script>

<template>
  <Card class="p-4 sm:p-6">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-2.5">
        <Users class="h-5 w-5 text-primary" />
        <h1 class="text-lg font-semibold">{{ labels.usersTitle }}</h1>
      </div>
      <div class="flex items-center gap-2 text-xs text-muted-foreground">
        <span>{{ page }} / {{ totalPages }}</span>
        <Button variant="outline" size="sm" :disabled="page <= 1 || loading" @click="loadUsers(page - 1)">
          {{ labels.prev }}
        </Button>
        <Button variant="outline" size="sm" :disabled="page >= totalPages || loading" @click="loadUsers(page + 1)">
          {{ labels.next }}
        </Button>
      </div>
    </div>

    <div class="relative mb-4">
      <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
      <Input v-model="searchQuery" type="search" placeholder="Filter by email, name, or role..." class="pl-9" />
    </div>

    <Alert v-if="errorMsg" variant="destructive" class="mb-4">
      <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
      <span>{{ errorMsg }}</span>
    </Alert>

    <Alert v-if="successMsg" variant="success" class="mb-4">
      <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
      <span>{{ successMsg }}</span>
    </Alert>

    <div v-if="loading" class="space-y-3">
      <Skeleton class="h-16 w-full" />
      <Skeleton class="h-16 w-full" />
    </div>

    <div v-else class="space-y-3">
      <div
        v-for="u in filteredUsers"
        :key="u.id"
        class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 rounded-lg border border-border bg-background/60 p-4"
      >
        <div class="min-w-0">
          <div class="font-medium text-foreground break-all">
            {{ u.email }}
            <span v-if="u.full_name" class="text-xs text-muted-foreground">({{ u.full_name }})</span>
          </div>
          <div class="mt-1.5 flex flex-wrap gap-1.5">
            <Badge v-for="r in u.roles" :key="r">{{ r }}</Badge>
            <Badge :variant="u.status === 'active' ? 'success' : 'destructive'">{{ u.status }}</Badge>
            <Badge :variant="u.mfa_enabled ? 'default' : 'secondary'">
              MFA: {{ u.mfa_enabled ? 'ON' : 'OFF' }}
            </Badge>
          </div>
        </div>

        <div class="flex flex-wrap gap-2">
          <Button
            v-if="u.mfa_enabled"
            variant="outline"
            size="sm"
            type="button"
            @click="askAction(u, 'reset-mfa')"
          >
            <ShieldOff class="h-3.5 w-3.5" />
            {{ labels.resetMfa }}
          </Button>
          <Button
            variant="destructive"
            size="sm"
            type="button"
            @click="askAction(u, 'force-password-reset')"
          >
            <KeyRound class="h-3.5 w-3.5" />
            {{ labels.forcePasswordReset }}
          </Button>
        </div>
      </div>
    </div>

    <Dialog
      v-model:open="modalOpen"
      :title="pendingAction?.type === 'reset-mfa' ? labels.resetMfa : labels.forcePasswordReset"
      :description="pendingAction?.type === 'reset-mfa' ? labels.resetMfaConfirm : labels.forceResetConfirm"
    >
      <div class="flex justify-end gap-2">
        <Button variant="outline" size="sm" type="button" @click="modalOpen = false">{{ labels.cancel }}</Button>
        <Button variant="destructive" size="sm" type="button" :disabled="acting" @click="runAction">
          {{ acting ? '...' : labels.confirm }}
        </Button>
      </div>
    </Dialog>
  </Card>
</template>
