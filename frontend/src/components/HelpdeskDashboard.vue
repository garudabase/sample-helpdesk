<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import Chart from 'chart.js/auto';
import { AlertTriangle, CheckCircle2, Clock, Ticket } from '@lucide/vue';
import Card from '@/components/ui/Card.vue';
import Badge from '@/components/ui/Badge.vue';
import Button from '@/components/ui/Button.vue';
import Skeleton from '@/components/ui/Skeleton.vue';

const props = defineProps<{
  userName: string;
}>();

interface TicketItem {
  id: string;
  ticket_number: string;
  subject: string;
  status: 'open' | 'in_progress' | 'resolved' | 'closed';
  priority: 'low' | 'medium' | 'high' | 'critical';
  category: string;
  sla_due_at: string;
  sla_breached: boolean;
  created_at: string;
}

const tickets = ref<TicketItem[]>([]);
const totalCount = ref(0);
const loading = ref(true);
const barCanvas = ref<HTMLCanvasElement | null>(null);
let chartInstance: Chart | null = null;

const openCount = computed(
  () => tickets.value.filter((t) => t.status === 'open' || t.status === 'in_progress').length,
);
const resolvedCount = computed(
  () => tickets.value.filter((t) => t.status === 'resolved' || t.status === 'closed').length,
);
const criticalOrBreachedCount = computed(
  () => tickets.value.filter((t) => t.sla_breached || t.priority === 'critical').length,
);

function renderChart() {
  const canvas = barCanvas.value;
  if (!canvas) return;
  const ctx = canvas.getContext('2d');
  if (!ctx) return;

  chartInstance?.destroy();

  const priorities = ['critical', 'high', 'medium', 'low'] as const;
  const counts = priorities.map((p) => tickets.value.filter((t) => t.priority === p).length);

  const isDark = document.documentElement.classList.contains('dark');
  const tickColor = isDark ? '#94A3B8' : '#64748B';
  const gridColor = isDark ? 'rgba(255,255,255,0.08)' : 'rgba(15,23,42,0.08)';

  chartInstance = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: ['Critical', 'High', 'Medium', 'Low'],
      datasets: [
        {
          label: 'Tickets by Priority',
          data: counts,
          backgroundColor: ['#DC2626', '#D97706', '#64748B', '#10B981'],
          borderRadius: 6,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
      },
      scales: {
        x: { ticks: { color: tickColor }, grid: { display: false } },
        y: { ticks: { color: tickColor, stepSize: 1 }, grid: { color: gridColor }, beginAtZero: true },
      },
    },
  });
}

onMounted(async () => {
  try {
    const res = await fetch('/api/tickets?limit=50');
    if (res.ok) {
      const data = await res.json();
      tickets.value = data.items ?? [];
      totalCount.value = data.pagination?.total ?? tickets.value.length;
    }
  } finally {
    loading.value = false;
    setTimeout(renderChart, 0);
  }
});

onUnmounted(() => {
  chartInstance?.destroy();
});
</script>

<template>
  <div class="space-y-6">
    <!-- Welcome Banner -->
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-xl font-bold tracking-tight">Welcome back, {{ props.userName }}</h1>
        <p class="text-sm text-muted-foreground">Helpdesk queue overview &amp; SLA health</p>
      </div>
      <div class="flex gap-2">
        <a href="/app/tickets">
          <Button size="sm">Open Ticket Queue</Button>
        </a>
      </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
      <Card class="p-4 space-y-1.5">
        <div class="flex items-center justify-between text-xs text-muted-foreground">
          <span>Total Tickets</span>
          <Ticket class="h-4 w-4 text-primary" />
        </div>
        <div class="text-2xl font-bold">{{ loading ? '—' : totalCount }}</div>
      </Card>

      <Card class="p-4 space-y-1.5">
        <div class="flex items-center justify-between text-xs text-muted-foreground">
          <span>Active Queue</span>
          <Clock class="h-4 w-4 text-amber-500" />
        </div>
        <div class="text-2xl font-bold">{{ loading ? '—' : openCount }}</div>
      </Card>

      <Card class="p-4 space-y-1.5">
        <div class="flex items-center justify-between text-xs text-muted-foreground">
          <span>Resolved</span>
          <CheckCircle2 class="h-4 w-4 text-emerald-500" />
        </div>
        <div class="text-2xl font-bold">{{ loading ? '—' : resolvedCount }}</div>
      </Card>

      <Card class="p-4 space-y-1.5">
        <div class="flex items-center justify-between text-xs text-muted-foreground">
          <span>Critical / SLA</span>
          <AlertTriangle class="h-4 w-4 text-red-500" />
        </div>
        <div class="text-2xl font-bold">{{ loading ? '—' : criticalOrBreachedCount }}</div>
      </Card>
    </div>

    <!-- Chart + Recent Tickets -->
    <div class="grid gap-6 lg:grid-cols-5">
      <Card class="p-5 lg:col-span-2 space-y-3">
        <div class="flex items-center justify-between">
          <h2 class="text-sm font-semibold">Tickets by Priority</h2>
          <span class="text-[11px] text-muted-foreground">Live queue</span>
        </div>
        <div class="h-52">
          <canvas ref="barCanvas" />
        </div>
      </Card>

      <Card class="p-5 lg:col-span-3 space-y-3">
        <div class="flex items-center justify-between">
          <h2 class="text-sm font-semibold">Recent Tickets</h2>
          <a href="/app/tickets" class="text-xs font-medium text-primary hover:underline">View all &rarr;</a>
        </div>

        <div v-if="loading" class="space-y-2.5">
          <Skeleton class="h-12 w-full" />
          <Skeleton class="h-12 w-full" />
          <Skeleton class="h-12 w-full" />
        </div>

        <div v-else-if="tickets.length === 0" class="rounded-lg border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
          No tickets yet. Create your first support ticket in the queue.
        </div>

        <div v-else class="divide-y divide-border">
          <a
            v-for="tk in tickets.slice(0, 5)"
            :key="tk.id"
            :href="`/app/tickets/${tk.id}`"
            class="flex items-center justify-between gap-3 py-2.5 hover:bg-secondary/20 rounded-md px-2 -mx-2 transition-colors"
          >
            <div class="min-w-0">
              <div class="flex items-center gap-2">
                <span class="font-mono text-[11px] font-semibold text-primary">{{ tk.ticket_number }}</span>
                <span class="truncate text-sm font-medium">{{ tk.subject }}</span>
              </div>
              <div class="text-[11px] text-muted-foreground capitalize">{{ tk.category }}</div>
            </div>
            <div class="flex shrink-0 items-center gap-1.5">
              <Badge :variant="tk.priority === 'critical' ? 'destructive' : tk.priority === 'high' ? 'warning' : 'secondary'">
                {{ tk.priority }}
              </Badge>
              <Badge variant="default">{{ tk.status }}</Badge>
            </div>
          </a>
        </div>
      </Card>
    </div>
  </div>
</template>
