<script setup lang="ts">
import { onMounted, ref } from 'vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import Badge from '@/components/ui/Badge.vue';
import Alert from '@/components/ui/Alert.vue';
import Skeleton from '@/components/ui/Skeleton.vue';

const props = defineProps<{
  ticketId: string;
  canResolve: boolean;
  canInternalNote: boolean;
}>();

interface CommentItem {
  id: string;
  body: string;
  is_internal: boolean;
  author: { id: string; email: string; full_name: string | null };
  created_at: string;
}

interface TicketDetail {
  id: string;
  ticket_number: string;
  subject: string;
  description: string;
  status: string;
  priority: string;
  category: string;
  sla_due_at: string;
  sla_breached: boolean;
  resolved_at: string | null;
  requester: { id: string; email: string; full_name: string | null };
  created_at: string;
  comments: CommentItem[];
}

const ticket = ref<TicketDetail | null>(null);
const loading = ref(true);
const error = ref('');
const replyBody = ref('');
const isInternal = ref(false);
const posting = ref(false);
const updatingStatus = ref(false);

async function loadTicket() {
  loading.value = true;
  error.value = '';
  try {
    const res = await fetch(`/api/tickets/${encodeURIComponent(props.ticketId)}`);
    const data = await res.json();
    if (!res.ok) {
      error.value = data.detail || 'Failed to load ticket.';
      return;
    }
    ticket.value = data;
  } catch {
    error.value = 'Network error while loading ticket.';
  } finally {
    loading.value = false;
  }
}

async function postComment() {
  if (!replyBody.value.trim()) return;
  posting.value = true;
  error.value = '';
  try {
    const res = await fetch(`/api/tickets/${encodeURIComponent(props.ticketId)}/comments`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        body: replyBody.value,
        is_internal: props.canInternalNote ? isInternal.value : false,
      }),
    });
    const data = await res.json();
    if (!res.ok) {
      error.value = data.detail || 'Failed to post reply.';
      return;
    }
    replyBody.value = '';
    isInternal.value = false;
    await loadTicket();
  } catch {
    error.value = 'Network error while posting reply.';
  } finally {
    posting.value = false;
  }
}

async function updateStatus(status: string) {
  updatingStatus.value = true;
  error.value = '';
  try {
    const res = await fetch(`/api/tickets/${encodeURIComponent(props.ticketId)}`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ status }),
    });
    const data = await res.json();
    if (!res.ok) {
      error.value = data.detail || 'Failed to update status.';
      return;
    }
    ticket.value = data;
  } catch {
    error.value = 'Network error while updating status.';
  } finally {
    updatingStatus.value = false;
  }
}

onMounted(loadTicket);
</script>

<template>
  <div class="space-y-6">
    <nav class="flex items-center gap-2 text-xs text-muted-foreground">
      <a href="/app" class="hover:text-foreground">Dashboard</a>
      <span>/</span>
      <a href="/app/tickets" class="hover:text-foreground">Tickets</a>
      <span>/</span>
      <span class="font-mono text-foreground">{{ ticket?.ticket_number ?? ticketId }}</span>
    </nav>

    <Alert v-if="error" variant="destructive">{{ error }}</Alert>

    <Card v-if="loading" class="space-y-3 p-6">
      <Skeleton class="h-6 w-1/3" />
      <Skeleton class="h-20 w-full" />
    </Card>

    <template v-else-if="ticket">
      <Card class="p-6 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
          <div class="space-y-1">
            <div class="flex items-center gap-2">
              <span class="font-mono text-xs font-semibold text-primary">{{ ticket.ticket_number }}</span>
              <Badge>{{ ticket.priority }}</Badge>
              <Badge variant="secondary">{{ ticket.status }}</Badge>
              <Badge v-if="ticket.sla_breached" variant="destructive">SLA Breached</Badge>
            </div>
            <h2 class="text-xl font-bold">{{ ticket.subject }}</h2>
            <p class="text-xs text-muted-foreground">
              Requested by {{ ticket.requester.full_name || ticket.requester.email }}
              &bull; SLA due {{ new Date(ticket.sla_due_at).toLocaleString() }}
            </p>
          </div>

          <div v-if="canResolve" class="flex flex-wrap gap-2">
            <Button
              v-if="ticket.status !== 'in_progress'"
              size="sm"
              variant="secondary"
              :disabled="updatingStatus"
              @click="updateStatus('in_progress')"
            >
              Mark In Progress
            </Button>
            <Button
              v-if="ticket.status !== 'resolved'"
              size="sm"
              :disabled="updatingStatus"
              @click="updateStatus('resolved')"
            >
              Resolve Ticket
            </Button>
            <Button
              v-if="ticket.status !== 'closed'"
              size="sm"
              variant="outline"
              :disabled="updatingStatus"
              @click="updateStatus('closed')"
            >
              Close
            </Button>
          </div>
        </div>

        <div class="rounded-lg border border-border bg-secondary/20 p-4 text-sm whitespace-pre-wrap">
          {{ ticket.description }}
        </div>
      </Card>

      <div class="space-y-3">
        <h3 class="text-sm font-semibold text-muted-foreground uppercase tracking-wide">
          Conversation ({{ ticket.comments.length }})
        </h3>

        <Card
          v-for="c in ticket.comments"
          :key="c.id"
          :class="[
            'p-4 space-y-2',
            c.is_internal ? 'border-amber-500/50 bg-amber-500/5' : '',
          ]"
        >
          <div class="flex items-center justify-between text-xs">
            <div class="flex items-center gap-2 font-medium">
              <span>{{ c.author.full_name || c.author.email }}</span>
              <Badge v-if="c.is_internal" variant="warning">Internal Note</Badge>
            </div>
            <span class="text-muted-foreground">{{ new Date(c.created_at).toLocaleString() }}</span>
          </div>
          <p class="text-sm whitespace-pre-wrap">{{ c.body }}</p>
        </Card>
      </div>

      <Card class="p-5">
        <form class="space-y-3" @submit.prevent="postComment">
          <label class="text-xs font-medium text-muted-foreground">Add Reply</label>
          <textarea
            v-model="replyBody"
            required
            rows="3"
            placeholder="Write a public reply or internal troubleshooting note..."
            class="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary/40"
          />
          <div class="flex flex-wrap items-center justify-between gap-3">
            <label v-if="canInternalNote" class="flex items-center gap-2 text-xs font-medium text-amber-500 cursor-pointer">
              <input v-model="isInternal" type="checkbox" class="rounded border-border" />
              Internal Agent Note (hidden from requester)
            </label>
            <span v-else />
            <Button type="submit" :disabled="posting">
              {{ posting ? 'Sending...' : 'Send Reply' }}
            </Button>
          </div>
        </form>
      </Card>
    </template>
  </div>
</template>
