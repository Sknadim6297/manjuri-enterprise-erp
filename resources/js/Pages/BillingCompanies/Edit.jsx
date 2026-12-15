import { Head, Link, router, useForm } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { route } from '@/utils/route';
import FormFields from './FormFields';

export default function Edit({ company }) {
    const addresses = Array.isArray(company.addresses) && company.addresses.length
        ? company.addresses
        : [company.address || '', company.address_2 || ''].filter((a, i, arr) => a || i === 0);

    const { data, setData, processing, errors } = useForm({
        name: company.name || '',
        is_gst_registered: !!company.is_gst_registered,
        gstin: company.gstin || '',
        pan: company.pan || '',
        address: company.address || '',
        address_2: company.address_2 || '',
        addresses: addresses.length ? addresses : [''],
        village: company.village || '',
        post_office: company.post_office || '',
        district: company.district || '',
        pin: company.pin || '',
        state: company.state || '',
        state_code: company.state_code || '',
        phone_1: company.phone_1 || '',
        phone_2: company.phone_2 || '',
        phone_3: company.phone_3 || '',
        email: company.email || '',
        declaration: company.declaration || '',
        jurisdiction: company.jurisdiction || '',
        authorised_signatory_label: company.authorised_signatory_label || 'Authorised Signatory',
        logo: null,
        use_text_branding: company.use_text_branding ?? true,
        invoice_number_format: company.invoice_number_format || '{n}/{fy}',
        invoice_sequence_start: company.invoice_sequence_start ?? 1,
        payment_terms: company.payment_terms || '',
        payment_mode: company.payment_mode || '',
        godown: company.godown || '',
        transport: company.transport || '',
        bank: company.bank || '',
        account_no: company.account_no || '',
        ifsc: company.ifsc || '',
        branch: company.branch || '',
        account_type: company.account_type || '',
        is_active: company.is_active ?? true,
        is_default: company.is_default ?? false,
    });

    const submit = (e) => {
        e.preventDefault();
        router.post(route('billing-companies.update', company.id), {
            ...data,
            is_gst_registered: data.is_gst_registered ? 1 : 0,
            use_text_branding: data.use_text_branding ? 1 : 0,
            is_active: data.is_active ? 1 : 0,
            is_default: data.is_default ? 1 : 0,
            _method: 'put',
        }, { forceFormData: true });
    };

    return (
        <SidebarLayout>
            <Head title={`Edit ${company.name}`} />
            <div className="p-6 max-w-5xl mx-auto">
                <div className="mb-6 flex items-center justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold text-gray-900 dark:text-white">Edit Billing Company</h1>
                        <p className="text-gray-600 dark:text-gray-400 mt-2">Historical invoices keep their original company snapshot</p>
                    </div>
                    <Link href={route('billing-companies.index')} className="text-primary-600">Back</Link>
                </div>

                <form onSubmit={submit} className="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-6">
                    <FormFields data={data} setData={setData} errors={errors} existingLogoUrl={company.logo_url} />
                    <div className="mt-8 flex gap-3">
                        <button type="submit" disabled={processing} className="bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 rounded-lg disabled:opacity-50">
                            Update Company
                        </button>
                        <Link href={route('billing-companies.index')} className="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600">Cancel</Link>
                    </div>
                </form>
            </div>
        </SidebarLayout>
    );
}
