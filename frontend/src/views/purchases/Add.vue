<template lang="html">
    <div class="main-content-wrapper mt-3">
        <div class="container-fluid">
            <div class="page-header">
                <h4 class="page-title mb-0">{{ $t('Add New Purchase') }}</h4>
                <v-btn class="text-none back-btn" color="blue-darken-3" variant="outlined" rounded="lg"
                    @click="router.push({ name: 'admin_purchases_list' })">
                    <i class="fa-solid fa-arrow-left me-2"></i>{{ $t('Back Purchases') }}
                </v-btn>
            </div>
            <div class="row">
                <div class="col-md-12">
                    <v-card class="purchase-form-card">
                        <form class="purchase-form" @submit.prevent="handleSubmit">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group mb-3">
                                        <label for="supplier_id">{{ $t('Supplier:') }}</label>
                                        <select id="supplier_id" class="form-control" v-model="form.supplier_id" required>
                                            <option value="" disabled>{{ $t('Select a Supplier') }}</option>
                                            <option v-for="supplier in suppliers" :key="supplier.id" :value="supplier.id">
                                                {{ supplier.name }}
                                            </option>
                                        </select>
                                        <div v-if="errors.supplier_id" class="error-msg">{{ errors.supplier_id }}</div>
                                    </div>
                                </div>

                                <div class="col-md-4">
                                    <div class="form-group mb-3">
                                        <label for="purchase_type">{{ $t('Purchase Type:') }}</label>
                                        <select id="purchase_type" class="form-control" v-model="form.purchase_type" required>
                                            <option value="asset_item">{{ $t('asset_item') }}</option>
                                            <option value="non_asset_item">{{ $t('non_asset_item') }}</option>
                                            <option value="service">{{ $t('service') }}</option>
                                        </select>
                                        <div v-if="errors.purchase_type" class="error-msg">{{ errors.purchase_type }}</div>
                                    </div>
                                </div>

                                <div class="col-md-4">
                                    <div class="form-group mb-3">
                                        <label for="invoice_number">{{ $t('Invoice Number:') }}</label>
                                        <input type="text" id="invoice_number" class="form-control"
                                            v-model="form.invoice_number" required />
                                        <div v-if="errors.invoice_number" class="error-msg">{{ errors.invoice_number }}</div>
                                    </div>
                                </div>

                                <div class="col-md-4">
                                    <div class="form-group mb-3">
                                        <label for="issue_date">{{ $t('Issue Date:') }}</label>
                                        <input type="date" id="issue_date" class="form-control"
                                            v-model="form.issue_date" required />
                                        <div v-if="errors.issue_date" class="error-msg">{{ errors.issue_date }}</div>
                                    </div>
                                </div>

                                <div class="col-md-4">
                                    <div class="form-group mb-3">
                                        <label for="purchase_date">{{ $t('Purchase Date:') }}</label>
                                        <input type="date" id="purchase_date" class="form-control"
                                            v-model="form.purchase_date" required />
                                        <div v-if="errors.purchase_date" class="error-msg">{{ errors.purchase_date }}</div>
                                    </div>
                                </div>

                                <div class="col-md-4">
                                    <div class="form-group mb-3">
                                        <label for="description">{{ $t('Description:') }}</label>
                                        <input type="text" id="description" class="form-control"
                                            v-model="form.description" />
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <WorkOrderOptionSelect v-model="form.work_order_id" :error="errors.work_order_id" />
                                </div>

                                <div class="col-md-6">
                                    <EmployeeSelect v-model="form.purchased_by_id" :label="$t('Purchase By:')"
                                        :error="errors.purchased_by_id" />
                                </div>

                                <div class="col-md-6">
                                    <div class="form-group mb-3">
                                        <label for="debit_account_id">{{ $t('Debit Account:') }}</label>
                                        <select id="debit_account_id" class="form-control" v-model="form.debit_account_id">
                                            <option value="">{{ $t('Default (Inventory / Purchases by type)') }}</option>
                                            <optgroup v-for="group in debitAccountGroups" :key="group.type" :label="$t(group.type)">
                                                <option v-for="account in group.accounts" :key="account.id" :value="account.id"
                                                    :disabled="!account.is_selectable">
                                                    {{ accountOptionText(account) }}
                                                </option>
                                            </optgroup>
                                        </select>
                                        <div v-if="errors.debit_account_id" class="error-msg">{{ errors.debit_account_id }}</div>
                                        <small class="text-muted">{{ $t('Leave blank for Inventory/Stock on asset items and Purchases on other types.') }}</small>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-group mb-3">
                                        <label for="credit_account_id">{{ $t('Credit Account:') }}</label>
                                        <select id="credit_account_id" class="form-control" v-model="form.credit_account_id">
                                            <option value="">{{ $t('Default (Accounts Payable)') }}</option>
                                            <optgroup v-for="group in creditAccountGroups" :key="group.type" :label="$t(group.type)">
                                                <option v-for="account in group.accounts" :key="account.id" :value="account.id"
                                                    :disabled="!account.is_selectable">
                                                    {{ accountOptionText(account) }}
                                                </option>
                                            </optgroup>
                                        </select>
                                        <div v-if="errors.credit_account_id" class="error-msg">{{ errors.credit_account_id }}</div>
                                    </div>
                                </div>

                                <div class="col-md-12">
                                    <div class="form-group mb-3">
                                        <label for="notes">{{ $t('Notes:') }}</label>
                                        <textarea id="notes" class="form-control" rows="2" v-model="form.notes"></textarea>
                                    </div>
                                </div>
                            </div>

                            <div class="section-heading">
                                <h5 class="mb-0">{{ $t('Items') }}</h5>
                            </div>

                            <InvoiceLineItems v-model:items="form.items" v-model:overall-discount="form.overall_discount"
                                v-model:overall-vat="form.overall_vat" :products="products" :errors="errors"
                                product-name-layout>
                                <template #bottom-left>
                                    <AttachmentInput v-model="form.attachment" :error="errors.attachment" />
                                </template>
                            </InvoiceLineItems>

                            <div class="row mt-3">
                                <div class="col-md-12 d-flex flex-wrap gap-2 form-actions">
                                    <v-btn type="submit" class="text-none text-white" color="blue-darken-4"
                                        rounded="lg" variant="flat" :disabled="isSubmitting" :loading="isSubmitting">
                                        {{ $t('Submit') }}
                                    </v-btn>
                                </div>
                            </div>
                        </form>
                    </v-card>
                </div>
            </div>
        </div>
    </div>

</template>
<script setup>
import AttachmentInput from '@/components/common/AttachmentInput.vue';
import EmployeeSelect from '@/components/common/EmployeeSelect.vue';
import InvoiceLineItems, { emptyInvoiceItem, SELECT_PRODUCT } from '@/components/common/InvoiceLineItems.vue';
import WorkOrderOptionSelect from '@/components/common/WorkOrderOptionSelect.vue';
import { useFetch } from '@/composables/useFetch';
import { useStoreForm } from '@/composables/useStoreForm';
import { accountOptionText, groupAccountsByType } from '@/helpers/accountOptions';
import { setToast } from "@/helpers/toast";
import { t } from '@/i18n';
import { useRouter } from 'vue-router';

const router = useRouter();

const { form, errors, isSubmitting, submit } = useStoreForm({
    supplier_id: '',
    purchase_type: 'asset_item',
    invoice_number: '',
    issue_date: new Date().toISOString().slice(0, 10),
    purchase_date: new Date().toISOString().slice(0, 10),
    work_order_id: '',
    description: '',
    notes: '',
    attachment: null,
    purchased_by_id: '',
    debit_account_id: '',
    credit_account_id: '',
    overall_discount: 0,
    overall_vat: 0,
    items: [{ ...emptyInvoiceItem(), product_id: SELECT_PRODUCT }],
})

const { items: suppliers, fetchData: loadSuppliers } = useFetch('/api/suppliers/options', { approved: 1, active_status: 1 })

// Only active products are offered; a line can still be a free-text custom item.
const { items: products, fetchData: loadProducts } = useFetch('/api/products/options', { active_status: 1 })

// Optional journal accounts; blank uses the backend's type-based defaults.
const { items: accounts, fetchData: loadAccounts } = useFetch('/api/ledger-accounts/options', {
    approved: 1,
    is_transaction: 1,
    active_status: 1,
    is_closed: 0,
    include_groups: 1,
})

const debitAccountGroups = computed(() => groupAccountsByType(accounts.value.filter((account) => account.id !== form.credit_account_id)))
const creditAccountGroups = computed(() => groupAccountsByType(accounts.value.filter((account) => account.id !== form.debit_account_id)))

const handleSubmit = async () => {
    if (form.items.some((item) => item.product_id === SELECT_PRODUCT)) {
        errors.items = t('Please select a product for every item.')
        return
    }

    const resp = await submit('/api/purchases', 'post')

    if (resp && resp.success) {
        setToast('success', resp.message)
        router.push({ name: 'admin_purchases_list' })
    }
}

onMounted(() => {
    loadSuppliers()
    loadProducts()
    loadAccounts()
})
</script>

<style scoped>
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin: 0 0 12px;
}

.page-title {
    font-size: 16px;
    font-weight: 700;
    color: #1f2937;
    letter-spacing: 0.4px;
    text-transform: uppercase;
}

.back-btn {
    transition: transform 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
}

.back-btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.10);
}

.purchase-form-card {
    margin: 0 0 15px;
    padding: 20px 24px !important;
    border-radius: 14px !important;
    border: 1px solid #eef2f7;
    box-shadow: 0 6px 22px rgba(15, 23, 42, 0.05);
}

.purchase-form :deep(.form-control),
.purchase-form :deep(.form-select) {
    border-radius: 8px;
    border-color: #dbe3ee;
    min-height: 38px;
    font-size: 13.5px;
    transition: border-color 0.18s ease, box-shadow 0.18s ease;
}

.purchase-form :deep(textarea.form-control) {
    min-height: 72px;
}

.purchase-form :deep(.form-control:focus),
.purchase-form :deep(.form-select:focus) {
    border-color: #60a5fa;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
}

.purchase-form :deep(label) {
    font-size: 13px;
    font-weight: 600;
    color: #475569;
    margin-bottom: 5px;
}

.purchase-form :deep(.items-heading) {
    display: none;
}

.section-heading {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 8px 0 12px;
    padding-bottom: 8px;
    border-bottom: 1px solid #eef2f7;
}

.section-heading h5 {
    font-size: 14px;
    font-weight: 700;
    color: #1f2937;
    letter-spacing: 0.4px;
    text-transform: uppercase;
}

.form-actions .v-btn {
    border-radius: 8px !important;
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.form-actions .v-btn:hover {
    transform: translateY(-1px);
}
</style>
