import { Head, Link } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { route } from '@/utils/route';

export default function Show({ company }) {
    const rows = [
        ['Name', company.name],
        ['GST Registered', company.is_gst_registered ? 'Yes' : 'No'],
        ['GSTIN', company.gstin || '—'],
        ['PAN', company.pan || '—'],
        ['State', `${company.state || '—'}${company.state_code ? ` (${company.state_code})` : ''}`],
        ['Address', company.address || '—'],
        ['Email', company.email || '—'],
        ['Phone', [company.phone_1, company.phone_2, company.phone_3].filter(Boolean).join(', ') || '—'],
        ['Invoice Format', company.invoice_number_format || '{n}/{fy}'],
        ['Sequence Start', company.invoice_sequence_start ?? 1],
        ['Jurisdiction', company.jurisdiction || '—'],
        ['Signatory', company.authorised_signatory_label || 'Authorised Signatory'],
        ['Status', company.is_active ? 'Active' : 'Inactive'],
        ['Default', company.is_default ? 'Yes' : 'No'],
        ['Invoices', company.invoices_count ?? 0],
    ];

    return (
        <SidebarLayout>
            <Head title={company.name} />
            <div className="p-6 max-w-4xl mx-auto">
                <div className="mb-6 flex items-center justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold text-gray-900 dark:text-white">{company.name}</h1>
                        <p className="text-gray-600 dark:text-gray-400 mt-2">Billing company details</p>
                    </div>
                    <div className="flex gap-3">
                        <Link href={route('billing-companies.edit', company.id)} className="bg-primary-600 text-white px-4 py-2 rounded-lg">Edit</Link>
                        <Link href={route('billing-companies.index')} className="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600">Back</Link>
                    </div>
                </div>

                <div className="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-6">
                    {(company.logo_url && !company.use_text_branding) && (
                        <img src={company.logo_url} alt={company.name} className="h-16 mb-6 object-contain" />
                    )}
                    <dl className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        {rows.map(([label, value]) => (
                            <div key={label}>
                                <dt className="text-sm text-gray-500">{label}</dt>
                                <dd className="text-gray-900 dark:text-white mt-1 whitespace-pre-wrap">{value}</dd>
                            </div>
                        ))}
                    </dl>
                    {company.declaration && (
                        <div className="mt-6">
                            <h2 className="text-sm text-gray-500">Declaration</h2>
                            <p className="mt-1 text-gray-900 dark:text-white whitespace-pre-wrap">{company.declaration}</p>
                        </div>
                    )}
                </div>
            </div>
        </SidebarLayout>
    );
}
