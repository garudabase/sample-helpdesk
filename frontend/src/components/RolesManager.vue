<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { AlertCircle, CheckCircle2, Plus, Shield } from '@lucide/vue';
import Alert from './ui/Alert.vue';
import Badge from './ui/Badge.vue';
import Button from './ui/Button.vue';
import Card from './ui/Card.vue';
import Input from './ui/Input.vue';
import Skeleton from './ui/Skeleton.vue';

interface RoleItem {
  id: string;
  name: string;
  description: string;
  is_system: boolean;
  permissions: string[];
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
const loading = ref(true);
const errorMsg = ref('');
const successMsg = ref('');
const name = ref('');
const description = ref('');
const creating = ref(false);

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
    const data = (await res.json()) as { roles?: RoleItem[] };
    roles.value = data.roles ?? [];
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
      body: JSON.stringify({ name: name.value, description: description.value }),
    });
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Failed (${res.status})`;
      return;
    }
    successMsg.value = props.labels.roleCreatedOk;
    name.value = '';
    description.value = '';
    await loadRoles();
  } finally {
    creating.value = false;
  }
}

onMounted(loadRoles);
</script>

<template>
  <div class="space-y-6">
    <Card class="p-6">
      <div class="mb-4 flex items-center gap-2.5">
        <Plus class="h-5 w-5 text-primary" />
        <h2 class="text-lg font-semibold">{{ labels.createRole }}</h2>
      </div>

      <Alert v-if="errorMsg" variant="destructive" class="mb-4">
        <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
        <span>{{ errorMsg }}</span>
      </Alert>

      <Alert v-if="successMsg" variant="success" class="mb-4">
        <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
        <span>{{ successMsg }}</span>
      </Alert>

      <form class="grid gap-3 sm:grid-cols-3" @submit.prevent="createRole">
        <Input v-model="name" type="text" required :placeholder="labels.roleName" />
        <Input v-model="description" type="text" :placeholder="labels.roleDesc" />
        <Button type="submit" :disabled="creating">{{ creating ? '...' : labels.createRole }}</Button>
      </form>
    </Card>

    <Card class="p-6">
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
          class="rounded-lg border border-border bg-background/60 p-4"
        >
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <span class="font-semibold text-foreground">{{ r.name }}</span>
              <p class="text-xs text-muted-foreground">{{ r.description }}</p>
            </div>
            <Badge v-if="r.is_system" variant="default">System</Badge>
          </div>
          <div v-if="r.permissions.length > 0" class="mt-3 flex flex-wrap gap-1.5">
            <Badge v-for="perm in r.permissions" :key="perm">{{ perm }}</Badge>
          </div>
        </div>
      </div>
    </Card>
  </div>
</template>
