<template lang="html">
    <div class="main-content-wrapper mt-3">
        <div class="container-fluid">
            <div class="page-header">
                <h4 class="page-title mb-0">{{ $t('Edit Purchase') }}</h4>
                <v-btn class="text-none back-btn" color="blue-darken-3" variant="outlined" rounded="lg"
                    @click="router.push({ name: 'admin_purchases_list' })">
                    <i class="fa-solid fa-arrow-left me-2"></i>{{ $t('Back Purchases') }}
                </v-btn>
            </div>
            <div class="row">
                <div class="col-md-12">
                    <v-card style="padding: 5px; margin: 0 0 15px;">
                        <form @submit.prevent="handleSubmit">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group mb-3">
                                        <label>{{ $t('Supplier:') }}</label>
                                        <input type="text" class="form-control" :value="supplierName" disabled />
                                        <small class="text-muted">{{ $t('A purchase\'s supplier cannot be changed after creation.') }}</small>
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

                                <div class="col-md-4">
                                    <WorkOrderOptionSelect v-model="form.work_order_id" :error="errors.work_order_id" />
                                </div>

                                <div class="col-md-4">
                                    <EmployeeSelect v-model="form.purchased_by_id" :label="$t('Purchase By:')"
                                        :error="errors.purchased_by_id" />
                                </div>

                                <div class="col-md-4">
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

                                <div class="col-md-4">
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

                            <hr>

                            <InvoiceLineItems v-model:items="form.items" v-model:overall-discount="form.overall_discount"
                                v-model:overall-vat="form.overall_vat" :products="products" :errors="errors"
                                product-name-layout
                                :note="$t('Totals are recalculated by the server on save; the linked supplier ledger entry is kept in sync automatically. Reducing the total below the amount already paid is rejected.')">
                                <template #bottom-left>
                                    <AttachmentInput v-model="form.attachment" v-model:remove="form.remove_attachment"
                                        :current-url="attachmentUrl" :error="errors.attachment" />
                                </template>
                                <template #totals>
                                    <tr>
                                        <td>{{ $t('Paid Amount') }}</td>
                                        <td class="text-end">{{ paidAmount.toFixed(2) }}</td>
                                    </tr>
                                    <tr class="fw-bold">
                                        <td>{{ $t('Due Amount') }}</td>
                                        <td class="text-end">{{ dueAmount.toFixed(2) }}</td>
                                    </tr>
                                </template>
                            </InvoiceLineItems>

                            <div class="row">
                                <div class="col-md-12">
                                    <v-btn type="submit" class="text-none text-white mr-2" color="blue-darken-4"
                                        rounded="0" variant="flat" :disabled="isSubmitting" :loading="isSubmitting">
                                        {{ $t('Update') }}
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
import axios from 'axios';
import AttachmentInput from '@/components/common/AttachmentInput.vue';
import EmployeeSelect from '@/components/common/EmployeeSelect.vue';
import InvoiceLineItems, { emptyInvoiceItem, toInvoiceFormItem, SELECT_PRODUCT } from '@/components/common/InvoiceLineItems.vue';
import WorkOrderOptionSelect from '@/components/common/WorkOrderOptionSelect.vue';
import { useFetch } from '@/composables/useFetch';
import { useStoreForm } from '@/composables/useStoreForm';
import { accountOptionText, groupAccountsByType } from '@/helpers/accountOptions';
import { setToast } from "@/helpers/toast";
import { t } from '@/i18n';
import { automatedAccountId, fetchAutomatedAccounts } from '@/helpers/automatedAccounts';
import { useRouter, useRoute } from 'vue-router';

const router = useRouter();
const route = useRoute();

const supplierName = ref('')
const paidAmount = ref(0)
const dueAmount = ref(0)
const attachmentUrl = ref('')

// supplier_id is intentionally not part of the submitted form — the backend
// does not accept changing a purchase's supplier after creation.
const { form, errors, isSubmitting, submit } = useStoreForm({
    purchase_type: 'asset_item',
    invoice_number: '',
    issue_date: '',
    purchase_date: '',
    work_order_id: '',
    description: '',
    notes: '',
    attachment: null,
    remove_attachment: 0,
    purchased_by_id: '',
    debit_account_id: '',
    credit_account_id: '',
    overall_discount: 0,
    overall_vat: 0,
    items: [{ ...emptyInvoiceItem(), product_id: SELECT_PRODUCT }],
})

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

    const resp = await submit(`/api/purchases/${route.params.id}`, 'put')

    if (resp && resp.success) {
        setToast('success', resp.message)
        router.push({ name: 'admin_purchases_list' })
    }
}

const loadPurchase = async () => {
    try {
        const { data } = await axios.get(`/api/purchases/${route.params.id}`)
        if (data.success) {
            const purchase = data.data
            supplierName.value = purchase.supplier_name
            paidAmount.value = Number(purchase.paid_amount)
            dueAmount.value = Number(purchase.due_amount)
            form.purchase_type = purchase.purchase_type
            form.invoice_number = purchase.invoice_number
            form.issue_date = purchase.issue_date
            form.purchase_date = purchase.purchase_date
            form.description = purchase.description
            form.work_order_id = purchase.work_order_id ?? ''
            form.notes = purchase.notes
            attachmentUrl.value = purchase.attachment_url ?? ''
            form.items = (purchase.items ?? []).map(toInvoiceFormItem)
            if (!form.items.length) form.items = [{ ...emptyInvoiceItem(), product_id: SELECT_PRODUCT }]
            form.overall_discount = purchase.overall_discount ?? 0
            form.overall_vat = purchase.overall_vat ?? 0
            form.purchased_by_id = purchase.purchased_by_id ?? ''

            const defaultDebitId = automatedAccountId(
                automatedAccounts.value,
                purchase.purchase_type === 'asset_item' ? 'inventory' : 'purchases',
            )
            const defaultCreditId = automatedAccountId(automatedAccounts.value, 'accounts_payable')
            const defaultDebit = accounts.value.find((account) => account.id === defaultDebitId)
            const defaultCredit = accounts.value.find((account) => account.id === defaultCreditId)

            form.debit_account_id = purchase.debit_account_id && purchase.debit_account_id !== defaultDebit?.id
                ? purchase.debit_account_id
                : ''
            form.credit_account_id = purchase.credit_account_id && purchase.credit_account_id !== defaultCredit?.id
                ? purchase.credit_account_id
                : ''
        }
    } catch (e) {
        console.error(e)
    }
}

const automatedAccounts = ref([])
const loadAutomatedAccounts = async () => {
    automatedAccounts.value = await fetchAutomatedAccounts()
}

onMounted(async () => {
    await Promise.all([loadAccounts(), loadAutomatedAccounts()])
    loadPurchase()
    loadProducts()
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

</style>
