<template lang="html">
    <Breadcrumb title="Sales Dashboard" />

    <div class="main-content-wrapper mt-4">
        <div class="container-fluid">
            <v-card class="filter-card mb-3">
                <form class="row g-2 align-items-end" @submit.prevent="load">
                    <div class="col-6 col-md-3">
                        <label class="form-label mb-1 small filter-label">{{ $t('From Date:') }}</label>
                        <input type="date" class="form-control filter-input" v-model="filters.from_date" />
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label mb-1 small filter-label">{{ $t('To Date:') }}</label>
                        <input type="date" class="form-control filter-input" v-model="filters.to_date" />
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label mb-1 small filter-label">{{ $t('Work Order Status:') }}</label>
                        <select class="form-select filter-input" v-model="filters.status">
                            <option value="">{{ $t('All statuses') }}</option>
                            <option v-for="name in statusOptions" :key="name" :value="name">{{ $t(name) }}</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-3 d-flex gap-2">
                        <v-btn type="submit" color="blue-darken-4" class="text-none flex-grow-1 filter-btn" :loading="loading">
                            <i class="fa-solid fa-filter me-2"></i> {{ $t('Filter') }}
                        </v-btn>
                        <v-btn class="text-none flex-grow-1 filter-btn" variant="outlined" @click="reset" :disabled="loading">
                            {{ $t('Reset') }}
                        </v-btn>
                    </div>
                </form>
                <small class="filter-note d-flex align-items-start gap-2 mt-3">
                    <i class="fa-solid fa-circle-info mt-1"></i>
                    <span>{{ $t('The date range applies to work order and invoice issue dates. The status filter applies to the work order totals, status overview and work order cards.') }}</span>
                </small>
            </v-card>

            <v-progress-linear v-if="loading && !data" indeterminate color="primary"></v-progress-linear>

            <template v-if="data">
                <!-- Summary cards -->
                <div class="row g-3 mb-3">
                    <div class="col-sm-6 col-xl-3" v-for="card in cards" :key="card.label">
                        <v-card class="stat-card dashboard-clickable" :style="{ '--card-color': card.color }"
                            role="button" tabindex="0"
                            :aria-label="$t('View details for {name}', { name: $t(card.label) })"
                            @click="openDetails(card)"
                            @keydown.enter.prevent="openDetails(card)"
                            @keydown.space.prevent="openDetails(card)">
                            <div class="stat-icon" :style="{ background: card.color }"><i :class="card.icon"></i></div>
                            <div class="min-w-0">
                                <div class="stat-label">{{ $t(card.label) }}</div>
                                <div class="stat-value">{{ money(card.amount) }}</div>
                                <div class="stat-sub">{{ card.sub }}</div>
                            </div>
                        </v-card>
                    </div>
                </div>

                <!-- Status overview -->
                <div class="row g-3 mb-3">
                    <div class="col-lg-7">
                        <v-card class="p-3 h-100 d-flex flex-column panel-card">
                            <h6 class="mb-3 card-heading">{{ $t('Work Order Status Overview') }}</h6>
                            <div class="status-grid">
                                <div class="status-tile dashboard-clickable" v-for="row in data.status_overview" :key="row.status"
                                    :style="{ borderLeftColor: statusColor(row.status) }"
                                    role="button" tabindex="0"
                                    :aria-label="$t('View details for {name}', { name: $t(row.status) })"
                                    @click="openStatusDetails(row.status)"
                                    @keydown.enter.prevent="openStatusDetails(row.status)"
                                    @keydown.space.prevent="openStatusDetails(row.status)">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span class="status-name">{{ $t(row.status) }}</span>
                                        <span class="status-count" :style="{ background: statusColor(row.status) }">{{ row.count }}</span>
                                    </div>
                                    <div class="status-amount">{{ money(row.total_amount) }}</div>
                                    <small class="status-received">{{ $t('Received') }}: {{ money(row.paid_amount) }}</small>
                                </div>
                            </div>
                        </v-card>
                    </div>
                    <div class="col-lg-5">
                        <v-card class="p-3 h-100 d-flex flex-column panel-card">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                                <h6 class="mb-0 card-heading">{{ $t('Amount by Status') }}</h6>
                                <span class="total-chip">{{ $t('Total') }}: {{ money(statusTotal) }}</span>
                            </div>
                            <div class="chart-box status-chart-box"><canvas ref="statusCanvas"></canvas></div>
                        </v-card>
                    </div>
                </div>

                <!-- Sales performance and due details: each box opens its data in a modal -->
                <div class="row g-3 mb-3">
                    <div class="col-md-4" v-for="section in sections" :key="section.id">
                        <v-card class="stat-card dashboard-clickable" :style="{ '--card-color': section.color }"
                            role="button" tabindex="0"
                            :aria-label="$t('View details for {name}', { name: $t(section.label) })"
                            @click="openSection(section)"
                            @keydown.enter.prevent="openSection(section)"
                            @keydown.space.prevent="openSection(section)">
                            <div class="stat-icon" :style="{ background: section.color }"><i :class="section.icon"></i></div>
                            <div class="min-w-0">
                                <div class="stat-label">{{ $t(section.label) }}</div>
                                <div class="stat-value">{{ money(section.amount) }}</div>
                                <div class="stat-sub">{{ section.sub }}</div>
                            </div>
                        </v-card>
                    </div>
                </div>
            </template>
        </div>

        <v-dialog v-model="sectionOpen" :max-width="activeSection?.id === 'collection_due' ? 1200 : 900"
            @after-enter="drawMonthlyChart" @after-leave="destroyMonthlyChart">
            <v-card v-if="activeSection && data" class="dashboard-dialog">
                <v-card-title class="d-flex justify-content-between align-items-center dialog-title">
                    <span>{{ $t(activeSection.label) }}</span>
                    <v-btn variant="text" class="text-none" @click="sectionOpen = false">{{ $t('Close') }}</v-btn>
                </v-card-title>
                <v-card-text>
                    <div class="date-range-pill">{{ detailsDateRange }}</div>

                    <template v-if="activeSection.id === 'summary'">
                        <table class="table table-sm mb-0">
                            <tbody>
                                <tr v-for="row in salesRows" :key="row.label" class="dashboard-clickable-row"
                                    role="button" tabindex="0"
                                    :aria-label="$t('View details for {name}', { name: $t(row.label) })"
                                    @click="openDetails(row)"
                                    @keydown.enter.prevent="openDetails(row)"
                                    @keydown.space.prevent="openDetails(row)">
                                    <td>{{ $t(row.label) }}</td>
                                    <td class="text-end fw-semibold">{{ row.value }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="mt-3 dashboard-clickable-row" role="button" tabindex="0"
                            :aria-label="$t('View details for {name}', { name: $t('Collection Rate') })"
                            @click="openDetails(collectionRateCard)"
                            @keydown.enter.prevent="openDetails(collectionRateCard)"
                            @keydown.space.prevent="openDetails(collectionRateCard)">
                            <div class="d-flex justify-content-between small">
                                <span>{{ $t('Collection Rate') }}</span>
                                <span>{{ data.sales_summary.collection_rate }}%</span>
                            </div>
                            <v-progress-linear :model-value="Math.min(data.sales_summary.collection_rate, 100)"
                                color="success" height="8" rounded></v-progress-linear>
                        </div>
                    </template>

                    <template v-else-if="activeSection.id === 'monthly'">
                        <div class="chart-box mb-3">
                            <canvas ref="monthlyCanvas"></canvas>
                        </div>
                        <div v-if="!data.monthly_sales.length" class="text-muted text-center small">
                            {{ $t('No invoices in this period.') }}
                        </div>
                        <div v-else class="table-responsive dialog-table-wrap">
                            <table class="table table-sm table-striped align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>{{ $t('Month') }}</th>
                                        <th class="text-end">{{ $t('Sales') }}</th>
                                        <th class="text-end">{{ $t('Received') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in data.monthly_sales" :key="row.month">
                                        <td>{{ row.month }}</td>
                                        <td class="text-end">{{ money(row.sales) }}</td>
                                        <td class="text-end">{{ money(row.received) }}</td>
                                    </tr>
                                </tbody>
                                <tfoot>
                                    <tr class="fw-bold">
                                        <td>{{ $t('Total') }}</td>
                                        <td class="text-end">{{ money(monthlyTotals.sales) }}</td>
                                        <td class="text-end">{{ money(monthlyTotals.received) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </template>

                    <template v-else-if="activeSection.id === 'collection_due'">
                        <div class="d-flex justify-content-end mb-2">
                            <span class="due-total-badge">{{ $t('Total Collection Due') }}: {{ money(data.collection_due.amount) }}</span>
                        </div>
                        <div class="table-responsive dialog-table-wrap">
                            <table class="table table-striped table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>{{ $t('Customer') }}</th>
                                        <th>{{ $t('Work Order No') }}</th>
                                        <th>{{ $t('Work Title') }}</th>
                                        <th class="text-end">{{ $t('Billed Amount') }}</th>
                                        <th class="text-end">{{ $t('Collected Amount') }}</th>
                                        <th class="text-end">{{ $t('Collection Due') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in data.collection_due_rows" :key="row.id">
                                        <td>{{ row.customer_name }}</td>
                                        <td>{{ row.work_order_no }}</td>
                                        <td>{{ row.work_title }}</td>
                                        <td class="text-end">{{ money(row.billed_amount) }}</td>
                                        <td class="text-end">{{ money(row.paid_amount) }}</td>
                                        <td class="text-end text-danger fw-semibold">{{ money(row.collection_due_amount) }}</td>
                                    </tr>
                                    <tr v-if="!data.collection_due_rows.length">
                                        <td colspan="6" class="text-center text-muted py-3">
                                            {{ $t('No work orders with a collection due.') }}
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot v-if="data.collection_due_rows.length">
                                    <tr class="fw-bold">
                                        <td colspan="3">{{ $t('Total') }}</td>
                                        <td class="text-end">{{ money(collectionDueTotals.billed) }}</td>
                                        <td class="text-end">{{ money(collectionDueTotals.collected) }}</td>
                                        <td class="text-end text-danger">{{ money(collectionDueTotals.due) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </template>
                </v-card-text>
                <v-card-actions v-if="activeSection.id !== 'summary'" class="justify-content-end">
                    <v-btn color="primary" class="text-none" :disabled="!sectionPrintRows.length" @click="printSection">
                        {{ $t('Print / Save as PDF') }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <v-dialog v-model="detailsOpen" max-width="1200">
            <v-card class="dashboard-dialog">
                <v-card-title class="d-flex justify-content-between align-items-center dialog-title">
                    <span>{{ detailsTitle }}</span>
                    <v-btn variant="text" class="text-none" @click="detailsOpen = false">{{ $t('Close') }}</v-btn>
                </v-card-title>
                <v-card-text>
                    <div class="date-range-pill">{{ detailsDateRange }}</div>
                    <v-progress-linear v-if="detailsLoading" indeterminate color="primary" class="mb-3"></v-progress-linear>
                    <div v-else-if="detailsData && detailsRows.length" class="table-responsive details-table-wrap">
                        <v-table density="compact">
                            <thead>
                                <tr>
                                    <th v-for="column in detailsColumns" :key="column.key" :class="{ 'text-end': column.type === 'money' }">
                                        {{ $t(column.label) }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, index) in detailsRows" :key="row.id ?? index">
                                    <td v-for="column in detailsColumns" :key="column.key" :class="{ 'text-end': column.type === 'money' }">
                                        {{ detailValue(row, column) }}
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="font-weight-bold">
                                    <th v-for="column in detailsColumns" :key="column.key" :class="{ 'text-end': column.type === 'money' }">
                                        {{ detailsTotalRow[column.key] ?? '' }}
                                    </th>
                                </tr>
                            </tfoot>
                        </v-table>
                    </div>
                    <div v-else-if="detailsData" class="text-center text-muted py-5">{{ $t('No records found.') }}</div>
                </v-card-text>
                <v-card-actions class="justify-content-end">
                    <v-btn color="primary" class="text-none" :disabled="!detailsRows.length" @click="printDetails">
                        {{ $t('Print / Save as PDF') }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<script setup>
import axios from 'axios'
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { toast } from 'vue3-toastify'
import {
    ArcElement, BarController, BarElement, CategoryScale, Chart, DoughnutController, Legend, LinearScale, Tooltip,
} from 'chart.js'
import Breadcrumb from '@/components/common/Breadcrumb.vue'
import { t } from '@/i18n'
import { usePrintable } from '@/composables/usePrintable'
import { money } from '@/views/hr/helpers'

Chart.register(ArcElement, BarController, BarElement, CategoryScale, DoughnutController, Legend, LinearScale, Tooltip)

const STATUS_COLORS = {
    Pending: '#f59e0b',
    'In Progress': '#2563eb',
    Completed: '#16a34a',
    Cancelled: '#dc2626',
}
const statusColor = (status) => STATUS_COLORS[status] ?? '#6b7280'

const filters = reactive({ from_date: '', to_date: '', status: '' })
const data = ref(null)
const loading = ref(false)
const statusOptions = ref([])
const statusCanvas = ref(null)
const monthlyCanvas = ref(null)
let statusChart = null
let monthlyChart = null
const detailsOpen = ref(false)
const detailsLoading = ref(false)
const detailsCard = ref(null)
const detailsData = ref(null)
const sectionOpen = ref(false)
const activeSection = ref(null)
const { printTable } = usePrintable()

const cards = computed(() => {
    const d = data.value
    return [
        {
            id: 'work_orders', label: 'Total Work Orders', amount: d.work_orders.total_amount, icon: 'fa-solid fa-clipboard-list',
            color: '#2563eb', sub: `${d.work_orders.count} ${t('work orders')}`, status: d.status,
        },
        {
            id: 'completed', label: 'Completed Work Orders', amount: d.completed.total_amount, icon: 'fa-solid fa-circle-check',
            color: '#16a34a', sub: `${d.completed.count} ${t('completed')}`,
        },
        {
            id: 'bill_submitted_not_paid', label: 'Bill Submitted But Not Paid', amount: d.bill_submitted_not_paid.amount, icon: 'fa-solid fa-hourglass-half',
            color: '#dc2626', sub: `${d.bill_submitted_not_paid.count} ${t('work orders with unbilled amount')}`,
        },
        {
            id: 'sales', label: 'Total Sales', amount: d.sales_summary.total_sales, icon: 'fa-solid fa-cart-shopping',
            color: '#7c3aed', sub: `${d.sales_summary.invoice_count} ${t('invoices')}`,
        },
    ]
})

const statusTotal = computed(() => (
    (data.value?.status_overview ?? []).reduce((sum, row) => sum + Number(row.total_amount || 0), 0)
))

const salesRows = computed(() => {
    const s = data.value.sales_summary
    return [
        { id: 'sales', label: 'Total Sales', value: money(s.total_sales) },
        { id: 'received', label: 'Total Received', value: money(s.total_received) },
        { id: 'outstanding', label: 'Outstanding Amount', value: money(s.outstanding) },
        { id: 'sales', label: 'Invoices', value: s.invoice_count },
        { id: 'sales', label: 'Average Invoice', value: money(s.average_invoice) },
        { id: 'largest', label: 'Largest Invoice', value: money(s.largest_invoice) },
    ]
})

const collectionRateCard = { id: 'sales', label: 'Collection Rate' }

const sections = computed(() => {
    const d = data.value
    return [
        {
            id: 'summary', label: 'Overall Sales Summary', amount: d.sales_summary.total_sales, icon: 'fa-solid fa-chart-pie',
            color: '#7c3aed', sub: `${d.sales_summary.collection_rate}% ${t('collected')}`,
        },
        {
            id: 'monthly', label: 'Monthly Sales vs Received', amount: d.sales_summary.total_received, icon: 'fa-solid fa-chart-column',
            color: '#0891b2', sub: `${d.monthly_sales.length} ${t('months')}`,
        },
        {
            id: 'collection_due', label: 'Total Collection Due', amount: d.collection_due.amount, icon: 'fa-solid fa-file-invoice-dollar',
            color: '#dc2626', sub: `${d.collection_due.count} ${t('work orders with collection due')}`,
        },
    ]
})

const openSection = (section) => {
    activeSection.value = section
    sectionOpen.value = true
}

const monthlyTotals = computed(() => {
    const rows = data.value.monthly_sales
    const sum = (key) => rows.reduce((total, row) => total + row[key], 0)
    return { sales: sum('sales'), received: sum('received') }
})

const monthlyPrintColumns = [
    { key: 'month', label: 'Month' },
    { key: 'sales', label: 'Sales', type: 'money' },
    { key: 'received', label: 'Received', type: 'money' },
]

const collectionDuePrintColumns = [
    { key: 'customer_name', label: 'Customer' },
    { key: 'work_order_no', label: 'Work Order No' },
    { key: 'work_title', label: 'Work Title' },
    { key: 'billed_amount', label: 'Billed Amount', type: 'money' },
    { key: 'paid_amount', label: 'Collected Amount', type: 'money' },
    { key: 'collection_due_amount', label: 'Collection Due', type: 'money' },
]

const sectionPrintRows = computed(() => {
    if (activeSection.value?.id === 'monthly') return data.value.monthly_sales
    if (activeSection.value?.id === 'collection_due') return data.value.collection_due_rows
    return []
})

const printSection = () => {
    const isMonthly = activeSection.value.id === 'monthly'
    const columns = isMonthly ? monthlyPrintColumns : collectionDuePrintColumns
    const totals = isMonthly
        ? monthlyTotals.value
        : { billed_amount: collectionDueTotals.value.billed, paid_amount: collectionDueTotals.value.collected, collection_due_amount: collectionDueTotals.value.due }

    printTable({
        title: t(activeSection.value.label),
        columns: columns.map((column) => ({
            label: t(column.label),
            key: column.key,
            align: column.type === 'money' ? 'right' : 'left',
            ...(column.type === 'money' ? { format: (value) => money(value) } : {}),
        })),
        items: sectionPrintRows.value,
        totalRow: Object.fromEntries(columns.map((column, index) => [
            column.key,
            column.type === 'money' ? money(totals[column.key] ?? 0) : (index === 0 ? t('Total') : ''),
        ])),
    })
}

const workOrderColumns = [
    { key: 'work_order_no', label: 'Work Order No' },
    { key: 'work_title', label: 'Work Title' },
    { key: 'quotation_for', label: 'Quotation For' },
    { key: 'customer_name', label: 'Customer' },
    { key: 'issue_date', label: 'Issue Date' },
    { key: 'status', label: 'Status', translate: true },
    { key: 'total_amount', label: 'Work Order Amount', type: 'money' },
    { key: 'retention_amount', label: 'Retention', type: 'money' },
    { key: 'billed_amount', label: 'Billed', type: 'money' },
    { key: 'unbilled_amount', label: 'Unbilled Amount', type: 'money' },
    { key: 'paid_amount', label: 'Collected', type: 'money' },
    { key: 'due_amount', label: 'Due Amount', type: 'money' },
]

const invoiceColumns = [
    { key: 'invoice_number', label: 'Invoice' },
    { key: 'customer_name', label: 'Customer' },
    { key: 'issue_date', label: 'Date' },
    { key: 'net_total', label: 'Net Total', type: 'money' },
    { key: 'paid_amount', label: 'Received', type: 'money' },
    { key: 'outstanding_amount', label: 'Outstanding Amount', type: 'money' },
]

const detailsTitle = computed(() => {
    if (!detailsCard.value) return ''
    const title = t(detailsCard.value.label)
    return detailsCard.value.status ? `${title} - ${t(detailsCard.value.status)}` : title
})

const detailsDateRange = computed(() => {
    const from = data.value?.from_date || t('All dates')
    const to = data.value?.to_date || t('All dates')
    return `${t('From Date')}: ${from} | ${t('To Date')}: ${to}`
})

const detailsColumns = computed(() => (
    ['work_orders', 'completed', 'bill_submitted_not_paid', 'collection_due'].includes(detailsCard.value?.id) ? workOrderColumns : invoiceColumns
))
const detailsRows = computed(() => detailsData.value?.rows ?? [])

const detailsTotalRow = computed(() => {
    const totals = detailsData.value?.totals ?? {}
    const row = {}
    detailsColumns.value.forEach((column, index) => {
        if (column.type === 'money') {
            row[column.key] = money(totals[column.key] ?? 0)
        } else if (index === 0) {
            row[column.key] = t('Total')
        }
    })
    return row
})

const detailValue = (row, column) => {
    const value = row[column.key]
    if (column.type === 'money') return money(value)
    if (column.translate && value) return t(value)
    return value || '-'
}

// Details use the filters the dashboard was last loaded with, so the rows add up to the value clicked.
const openDetails = async (card) => {
    detailsCard.value = card
    detailsData.value = null
    detailsOpen.value = true
    detailsLoading.value = true

    const params = { card: card.id }
    if (data.value.from_date) params.from_date = data.value.from_date
    if (data.value.to_date) params.to_date = data.value.to_date
    const status = card.status ?? data.value.status
    if (status) params.status = status

    try {
        const response = await axios.get('/api/accounting/reports/sales-dashboard-details', { params })
        if (response.data.success) detailsData.value = response.data.data
    } catch (e) {
        toast.error(e.response?.data?.message || t('Failed to load dashboard details.'))
    } finally {
        detailsLoading.value = false
    }
}

const openStatusDetails = (status) => openDetails({ id: 'work_orders', label: 'Work Orders', status })

const printDetails = () => {
    printTable({
        title: detailsTitle.value,
        columns: detailsColumns.value.map((column) => ({
            label: t(column.label),
            key: column.key,
            align: column.type === 'money' ? 'right' : 'left',
            ...(column.type === 'money' ? { format: (value) => money(value) } : {}),
            ...(column.translate ? { format: (value) => (value ? t(value) : '-') } : {}),
        })),
        items: detailsRows.value,
        totalRow: detailsTotalRow.value,
    })
}

const collectionDueTotals = computed(() => {
    const rows = data.value.collection_due_rows
    const sum = (key) => rows.reduce((total, row) => total + row[key], 0)
    return { billed: sum('billed_amount'), collected: sum('paid_amount'), due: sum('collection_due_amount') }
})

const drawCharts = async () => {
    await nextTick()
    statusChart?.destroy()

    if (statusCanvas.value) {
        const rows = data.value.status_overview
        statusChart = new Chart(statusCanvas.value, {
            type: 'doughnut',
            data: {
                labels: rows.map((row) => t(row.status)),
                datasets: [{ data: rows.map((row) => row.total_amount), backgroundColor: rows.map((row) => statusColor(row.status)) }],
            },
            options: {
                maintainAspectRatio: false,
                cutout: '65%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { boxWidth: 12, padding: 10, font: { size: 11 } },
                    },
                },
            },
        })
    }
}

// The monthly chart lives in the modal, so it is drawn once the modal has opened (the canvas needs its size).
const drawMonthlyChart = () => {
    destroyMonthlyChart()
    if (activeSection.value?.id !== 'monthly' || !monthlyCanvas.value) return

    const rows = data.value.monthly_sales
    monthlyChart = new Chart(monthlyCanvas.value, {
        type: 'bar',
        data: {
            labels: rows.map((row) => row.month),
            datasets: [
                { label: t('Sales'), data: rows.map((row) => row.sales), backgroundColor: '#7c3aed' },
                { label: t('Received'), data: rows.map((row) => row.received), backgroundColor: '#16a34a' },
            ],
        },
        options: { maintainAspectRatio: false, scales: { y: { beginAtZero: true } }, plugins: { legend: { position: 'bottom' } } },
    })
}

const destroyMonthlyChart = () => {
    monthlyChart?.destroy()
    monthlyChart = null
}

const load = async () => {
    loading.value = true
    try {
        const params = Object.fromEntries(Object.entries(filters).filter(([, value]) => value))
        const response = await axios.get('/api/accounting/reports/sales-dashboard', { params })
        if (response.data.success) {
            data.value = response.data.data
            filters.from_date = data.value.from_date || ''
            filters.to_date = data.value.to_date || ''
            statusOptions.value = data.value.statuses
            await drawCharts()
        }
    } catch (e) {
        toast.error(e.response?.data?.message || t('Failed to load dashboard.'))
    } finally {
        loading.value = false
    }
}

const reset = () => {
    Object.assign(filters, { from_date: '', to_date: '', status: '' })
    load()
}

onMounted(load)

onBeforeUnmount(() => {
    statusChart?.destroy()
    monthlyChart?.destroy()
})
</script>

<style scoped>
.filter-card {
    padding: 18px 20px !important;
    border-radius: 12px !important;
    border: 1px solid #e8edf5;
    background: linear-gradient(135deg, #f8fafc 0%, #ffffff 65%);
}

.filter-label {
    font-weight: 600;
    color: #475569;
}

.filter-input {
    border-radius: 8px;
    border-color: #dbe3ee;
    height: 38px;
    font-size: 13px;
}

.filter-input:focus {
    border-color: #60a5fa;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
}

.filter-btn {
    border-radius: 8px !important;
    letter-spacing: 0;
    min-height: 38px;
}

.filter-note {
    color: #6b7280;
    font-size: 12.5px;
    line-height: 1.4;
}

.panel-card {
    border-radius: 14px !important;
    border: 1px solid #eef2f7;
    box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
}

.card-heading {
    font-size: 15px;
    font-weight: 700;
    color: #1f2937;
    letter-spacing: 0.1px;
}

.total-chip {
    padding: 4px 12px;
    border-radius: 999px;
    background: #eff6ff;
    color: #1d4ed8;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.stat-card {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 18px 20px;
    height: 100%;
    border-radius: 14px !important;
    border: 1px solid #eef2f7;
    border-top: 3px solid var(--card-color, #e5e7eb);
    background: #fff;
    box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
}

.stat-card > .min-w-0 {
    flex: 1 1 auto;
}

.stat-icon {
    width: 52px;
    height: 52px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-size: 21px;
    flex-shrink: 0;
    box-shadow: 0 6px 14px rgba(15, 23, 42, 0.14);
}

.stat-label {
    font-size: 13px;
    line-height: 1.3;
    color: #64748b;
    overflow-wrap: normal;
    word-break: normal;
    text-wrap: balance;
}

.stat-value {
    font-size: 22px;
    font-weight: 700;
    color: #111827;
    white-space: nowrap;
    overflow-wrap: normal;
    font-variant-numeric: tabular-nums;
}

.stat-sub {
    font-size: 12px;
    line-height: 1.3;
    color: #64748b;
    overflow-wrap: normal;
    word-break: normal;
}

.status-grid {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    grid-auto-rows: 1fr;
    gap: 12px;
    flex: 1 1 auto;
}

.status-grid .status-tile {
    grid-column: span 2;
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 2px;
}

.status-grid .status-tile:only-child {
    grid-column: span 6;
}

.status-grid .status-tile:nth-child(1):nth-last-child(2),
.status-grid .status-tile:nth-child(2):nth-last-child(1) {
    grid-column: span 3;
}

.status-grid .status-tile:nth-child(1):nth-last-child(4),
.status-grid .status-tile:nth-child(2):nth-last-child(3),
.status-grid .status-tile:nth-child(3):nth-last-child(2),
.status-grid .status-tile:nth-child(4):nth-last-child(1) {
    grid-column: span 3;
}

.status-grid .status-tile:nth-child(4):nth-last-child(2),
.status-grid .status-tile:nth-child(5):last-child {
    grid-column: span 3;
}

.status-tile {
    border: 1px solid #e5e7eb;
    border-left: 5px solid #6b7280;
    border-radius: 10px;
    padding: 14px 16px;
    height: 100%;
    background: #fff;
    transition: background 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
}

.status-tile:hover {
    background: #f8fafc;
}

.status-name {
    font-size: 14px;
    font-weight: 600;
    color: #1f2937;
}

.status-count {
    font-size: 15px;
    font-weight: 700;
    line-height: 1.2;
    padding: 4px 10px;
    min-width: 34px;
    border-radius: 999px;
    text-align: center;
    color: #fff;
    flex-shrink: 0;
}

.status-amount {
    font-size: 20px;
    font-weight: 700;
    color: #111827;
    font-variant-numeric: tabular-nums;
}

.status-received {
    font-size: 12px;
    color: #64748b;
}

.chart-box {
    position: relative;
    height: 260px;
}

.status-chart-box {
    flex: 1 1 auto;
    height: auto;
    min-height: 260px;
}

.min-w-0 {
    min-width: 0;
}

.dashboard-clickable {
    cursor: pointer;
    transition: box-shadow 0.15s ease, transform 0.15s ease;
}

.dashboard-clickable:hover,
.dashboard-clickable:focus-visible {
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.16);
    transform: translateY(-2px);
    outline: none;
}

.dashboard-clickable-row {
    cursor: pointer;
}

.dashboard-clickable-row:hover,
.dashboard-clickable-row:focus-visible {
    background: rgba(37, 99, 235, 0.06);
    outline: none;
}

.dashboard-dialog {
    border-radius: 14px !important;
    overflow: hidden;
}

.dialog-title {
    padding: 18px 22px;
    border-bottom: 1px solid #eef2f7;
    font-size: 16px;
    font-weight: 700;
    color: #1f2937;
}

.date-range-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 12px;
    margin-bottom: 12px;
    border-radius: 999px;
    background: #f1f5f9;
    color: #475569;
    font-size: 12px;
}

.dialog-table-wrap,
.details-table-wrap {
    border: 1px solid #e9eef5;
    border-radius: 10px;
    overflow: hidden;
}

.dialog-table-wrap :deep(thead th),
.details-table-wrap :deep(thead th) {
    background: #f8fafc;
    color: #475569;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: 0.3px;
    text-transform: uppercase;
}

.dialog-table-wrap :deep(tbody tr:hover),
.details-table-wrap :deep(tbody tr:hover) {
    background: #f5f8ff;
}

.dialog-table-wrap :deep(tfoot td),
.details-table-wrap :deep(tfoot th) {
    background: #f8fafc;
    border-top: 1px solid #e2e8f0;
}

.due-total-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 14px;
    border-radius: 999px;
    background: #dc2626;
    color: #fff;
    font-size: 14px;
    font-weight: 600;
}
</style>
