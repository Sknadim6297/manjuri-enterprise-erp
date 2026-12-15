import { Head, Link, useForm } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { route } from '@/utils/route';
import FormFields from './FormFields';

export default function Create() {
    const { data, setData, post, processing, errors, transform } = useForm({
        name: '',
        is_gst_registered: false,
        gstin: '',
        pan: '',
        address: '',
        address_2: '',
        addresses: [''],
        village: '',
        post_office: '',
        district: '',
        pin: '',
        state: '',
        state_code: '',
        phone_1: '',
        phone_2: '',
        phone_3: '',
        email: '',
        declaration: 'We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.',
        jurisdiction: '',
        authorised_signatory_label: 'Authorised Signatory',
        logo: null,
        use_text_branding: true,
        invoice_number_format: '{n}/{fy}',
        invoice_sequence_start: 1,
        payment_terms: '',
        payment_mode: '',
        godown: '',
        transport: '',
        bank: '',
        account_no: '',
        ifsc: '',
        branch: '',
        account_type: '',
        is_active: true,
        is_default: false,
    });

    const submit = (e) => {
        e.preventDefault();
        transform((form) => ({
            ...form,
            is_gst_registered: form.is_gst_registered ? 1 : 0,
            use_text_branding: form.use_text_branding ? 1 : 0,
            is_active: form.is_active ? 1 : 0,
            is_default: form.is_default ? 1 : 0,
        }));
        post(route('billing-companies.store'), { forceFormData: true });
    };

    return (
        <SidebarLayout>
            <Head title="Add Company" />
            <div className="p-6 max-w-5xl mx-auto">
                <div className="mb-6 flex items-center justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold text-gray-900 dark:text-white">Add Billing Company</h1>
                        <p className="text-gray-600 dark:text-gray-400 mt-2">Used only for sales invoice branding and GST</p>
                    </div>
                    <Link href={route('billing-companies.index')} className="text-primary-600">Back</Link>
                </div>

                <form onSubmit={submit} className="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-6">
                    <FormFields data={data} setData={setData} errors={errors} />
                    <div className="mt-8 flex gap-3">
                        <button type="submit" disabled={processing} className="bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 rounded-lg disabled:opacity-50">
                            Save Company
                        </button>
                        <Link href={route('billing-companies.index')} className="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600">Cancel</Link>
                    </div>
                </form>
            </div>
        </SidebarLayout>
    );
}
