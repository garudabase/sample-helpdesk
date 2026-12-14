<script setup lang="ts">
import { onMounted, ref } from 'vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import Input from '@/components/ui/Input.vue';
import Badge from '@/components/ui/Badge.vue';
import Alert from '@/components/ui/Alert.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Fab from '@/components/ui/Fab.vue';
import Skeleton from '@/components/ui/Skeleton.vue';
import { parseProblemDetails } from '@/lib/errors';

interface TicketItem {
  id: string;
  ticket_number: string;
  subject: string;
  status: 'open' | 'in_progress' | 'resolved' | 'closed';
  priority: 'low' | 'medium' | 'high' | 'critical';
  category: string;
  sla_due_at: string;
  sla_breached: boolean;
  requester: { id: string; email: string; full_name: string | null };
  created_at: string;
}

const tickets = ref<TicketItem[]>([]);
const loading = ref(true);
const error = ref('');
const page = ref(1);
const totalPages = ref(1);
const total = ref(0);

const filterQ = ref('');
const filterStatus = ref('');
const filterPriority = ref('');

const showCreate = ref(false);
const creating = ref(false);
const createError = ref('');
const fieldErrors = ref<Record<string, string>>({});
const newSubject = ref('');
const newDescription = ref('');
const newPriority = ref<'low' | 'medium' | 'high' | 'critical'>('medium');
const newCategory = ref<'general' | 'billing' | 'access' | 'bug' | 'feature'>('general');

async function loadTickets(targetPage = 1) {
  loading.value = true;
  error.value = '';
  try {
    const params = new URLSearchParams({ page: String(targetPage), limit: '15' });
    if (filterQ.value.trim()) params.set('q', filterQ.value.trim());
    if (filterStatus.value) params.set('status', filterStatus.value);
    if (filterPriority.value) params.set('priority', filterPriority.value);

    const res = await fetch(`/api/tickets?${params.toString()}`);
    const data = await res.json();
    if (!res.ok) {
      error.value = data.detail || 'Failed to load tickets.';
      return;
    }
    tickets.value = data.items ?? [];
    page.value = data.pagination?.page ?? 1;
    totalPages.value = data.pagination?.total_pages ?? 1;
    total.value = data.pagination?.total ?? tickets.value.length;
  } catch {
    error.value = 'Network error while fetching tickets.';
  } finally {
    loading.value = false;
  }
}

async function submitTicket() {
  creating.value = true;
  createError.value = '';
  fieldErrors.value = {};
  try {
    const res = await fetch('/api/tickets', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Idempotency-Key': typeof crypto !== 'undefined' && 'randomUUID' in crypto
          ? crypto.randomUUID()
          : `tk_${Date.now()}`,
      },
      body: JSON.stringify({
        subject: newSubject.value,
        description: newDescription.value,
        priority: newPriority.value,
        category: newCategory.value,
      }),
    });
    const data = await res.json();
    if (!res.ok) {
      const parsed = parseProblemDetails(data);
      fieldErrors.value = parsed.fieldErrors;
      createError.value = Object.keys(parsed.fieldErrors).length === 0 ? parsed.message : '';
      return;
    }
    showCreate.value = false;
    newSubject.value = '';
    newDescription.value = '';
    newPriority.value = 'medium';
    newCategory.value = 'general';
    await loadTickets(1);
  } catch {
    createError.value = 'Network error while creating ticket.';
  } finally {
    creating.value = false;
  }
}

function priorityVariant(priority: TicketItem['priority']): 'destructive' | 'warning' | 'secondary' | 'default' {
  if (priority === 'critical') return 'destructive';
  if (priority === 'high') return 'warning';
  if (priority === 'medium') return 'default';
  return 'secondary';
}

function statusVariant(status: TicketItem['status']): 'success' | 'warning' | 'secondary' | 'default' {
  if (status === 'resolved') return 'success';
  if (status === 'in_progress') return 'warning';
  if (status === 'closed') return 'secondary';
  return 'default';
}

onMounted(() => {
  loadTickets(1);
});
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h2 class="text-lg font-semibold">Support Queue</h2>
        <p class="text-sm text-muted-foreground">
          {{ total }} ticket(s) &bull; SLA-tracked B2B Helpdesk
        </p>
      </div>
      <Button @click="showCreate = true">+ New Ticket</Button>
    </div>

    <Card class="p-4">
      <form class="grid gap-3 md:grid-cols-4" @submit.prevent="loadTickets(1)">
        <Input v-model="filterQ" placeholder="Search subject or HD-..." />
        <select
          v-model="filterStatus"
          class="h-10 rounded-lg border border-border bg-background px-3 text-sm text-foreground"
        >
          <option value="">All Statuses</option>
          <option value="open">Open</option>
          <option value="in_progress">In Progress</option>
          <option value="resolved">Resolved</option>
          <option value="closed">Closed</option>
        </select>
        <select
          v-model="filterPriority"
          class="h-10 rounded-lg border border-border bg-background px-3 text-sm text-foreground"
        >
          <option value="">All Priorities</option>
          <option value="critical">Critical (2h SLA)</option>
          <option value="high">High (8h SLA)</option>
          <option value="medium">Medium (24h SLA)</option>
          <option value="low">Low (72h SLA)</option>
        </select>
        <Button type="submit" variant="secondary">Apply Filters</Button>
      </form>
    </Card>

    <Alert v-if="error" variant="destructive">{{ error }}</Alert>

    <Card class="overflow-hidden">
      <div v-if="loading" class="space-y-3 p-6">
        <Skeleton class="h-10 w-full" />
        <Skeleton class="h-10 w-full" />
        <Skeleton class="h-10 w-full" />
      </div>

      <div v-else-if="tickets.length === 0" class="p-10 text-center text-sm text-muted-foreground">
        No tickets match the current filters.
      </div>

      <div v-else class="divide-y divide-border md:hidden">
        <a
          v-for="tk in tickets"
          :key="tk.id"
          :href="`/app/tickets/${tk.id}`"
          class="block p-4 space-y-2 hover:bg-secondary/20 transition-colors"
        >
          <div class="flex items-center justify-between gap-2">
            <span class="font-mono text-xs font-semibold text-primary">{{ tk.ticket_number }}</span>
            <div class="flex items-center gap-1.5">
              <Badge :variant="priorityVariant(tk.priority)">{{ tk.priority }}</Badge>
              <Badge :variant="statusVariant(tk.status)">{{ tk.status }}</Badge>
            </div>
          </div>
          <div class="font-medium text-sm text-foreground">{{ tk.subject }}</div>
          <div class="flex items-center justify-between text-xs text-muted-foreground">
            <span class="capitalize">{{ tk.category }} &bull; {{ tk.requester.full_name || tk.requester.email }}</span>
            <span v-if="tk.sla_breached" class="font-semibold text-destructive">SLA Breached</span>
          </div>
        </a>
      </div>

      <div v-if="!loading && tickets.length > 0" class="hidden md:block overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-border bg-secondary/40 text-xs uppercase text-muted-foreground">
            <tr>
              <th class="px-4 py-3">Ticket</th>
              <th class="px-4 py-3">Subject</th>
              <th class="px-4 py-3">Priority</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">SLA</th>
              <th class="px-4 py-3">Requester</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border">
            <tr v-for="tk in tickets" :key="tk.id" class="hover:bg-secondary/20 transition-colors">
              <td class="px-4 py-3 font-mono text-xs font-semibold text-primary">
                <a :href="`/app/tickets/${tk.id}`" class="hover:underline">{{ tk.ticket_number }}</a>
              </td>
              <td class="px-4 py-3 font-medium">
                <a :href="`/app/tickets/${tk.id}`" class="hover:text-primary hover:underline">
                  {{ tk.subject }}
                </a>
                <div class="text-xs text-muted-foreground capitalize">{{ tk.category }}</div>
              </td>
              <td class="px-4 py-3">
                <Badge :variant="priorityVariant(tk.priority)">{{ tk.priority }}</Badge>
              </td>
              <td class="px-4 py-3">
                <Badge :variant="statusVariant(tk.status)">{{ tk.status }}</Badge>
              </td>
              <td class="px-4 py-3 text-xs">
                <span v-if="tk.sla_breached" class="font-semibold text-destructive">Breached</span>
                <span v-else class="text-muted-foreground">
                  {{ new Date(tk.sla_due_at).toLocaleString() }}
                </span>
              </td>
              <td class="px-4 py-3 text-xs text-muted-foreground">
                {{ tk.requester.full_name || tk.requester.email }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="totalPages > 1" class="flex items-center justify-between border-t border-border px-4 py-3 text-xs">
        <span class="text-muted-foreground">Page {{ page }} of {{ totalPages }}</span>
        <div class="flex gap-2">
          <Button size="sm" variant="secondary" :disabled="page <= 1" @click="loadTickets(page - 1)">
            Previous
          </Button>
          <Button size="sm" variant="secondary" :disabled="page >= totalPages" @click="loadTickets(page + 1)">
            Next
          </Button>
        </div>
      </div>
    </Card>

    <Fab class="md:hidden" aria-label="Create new ticket" label="New Ticket" @click="showCreate = true" />

    <Dialog :open="showCreate" title="Create Support Ticket" @close="showCreate = false">
      <form class="space-y-4" @submit.prevent="submitTicket">
        <Alert v-if="createError" variant="destructive">{{ createError }}</Alert>
        <div class="space-y-1.5">
          <label class="text-xs font-medium text-muted-foreground">Subject</label>
          <Input
            v-model="newSubject"
            placeholder="Brief summary of the issue"
            :class="fieldErrors.subject ? 'border-destructive focus-visible:ring-destructive' : ''"
          />
          <p v-if="fieldErrors.subject" class="text-xs text-red-400">{{ fieldErrors.subject }}</p>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div class="space-y-1.5">
            <label class="text-xs font-medium text-muted-foreground">Priority</label>
            <select
              v-model="newPriority"
              class="h-10 w-full rounded-lg border border-border bg-background px-3 text-base md:text-sm"
            >
              <option value="low">Low</option>
              <option value="medium">Medium</option>
              <option value="high">High</option>
              <option value="critical">Critical</option>
            </select>
          </div>
          <div class="space-y-1.5">
            <label class="text-xs font-medium text-muted-foreground">Category</label>
            <select
              v-model="newCategory"
              class="h-10 w-full rounded-lg border border-border bg-background px-3 text-base md:text-sm"
            >
              <option value="general">General</option>
              <option value="access">Access / SSO</option>
              <option value="billing">Billing</option>
              <option value="bug">Bug</option>
              <option value="feature">Feature Request</option>
            </select>
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="text-xs font-medium text-muted-foreground">Description</label>
          <textarea
            v-model="newDescription"
            rows="4"
            placeholder="Steps to reproduce, impact, tenant ID..."
            :class="[
              'w-full rounded-lg border bg-background px-3 py-2 text-base md:text-sm text-foreground focus:outline-none focus:ring-2',
              fieldErrors.description
                ? 'border-destructive focus:ring-destructive/40'
                : 'border-border focus:ring-primary/40',
            ]"
          />
          <p v-if="fieldErrors.description" class="text-xs text-red-400">{{ fieldErrors.description }}</p>
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <Button type="button" variant="secondary" @click="showCreate = false">Cancel</Button>
          <Button type="submit" :disabled="creating">
            {{ creating ? 'Submitting...' : 'Submit Ticket' }}
          </Button>
        </div>
      </form>
    </Dialog>
  </div>
</template>
