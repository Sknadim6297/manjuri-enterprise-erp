import { useMemo } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { route } from '@/utils/route';

const ZERO_CLASSIFICATIONS = ['exempted', 'exempt', 'nil_rated', 'non_gst'];

export default function Edit({ gstMaster, classifications = [] }) {
    const { data, setData, put, processing, errors } = useForm({
        tax_name: gstMaster.tax_name || '',
        classification: gstMaster.classification || 'non_exempted',
        gst_percentage: String(gstMaster.gst_percentage ?? 0),
        cgst_percentage: String(gstMaster.cgst_percentage ?? 0),
        sgst_percentage: String(gstMaster.sgst_percentage ?? 0),
        igst_percentage: String(gstMaster.igst_percentage ?? 0),
        is_active: !!gstMaster.is_active,
    });

    const isZeroTax = useMemo(() => ZERO_CLASSIFICATIONS.includes(data.classification), [data.classification]);

    const submit = (e) => {
        e.preventDefault();
        put(route('gst-masters.update', gstMaster.id));
    };

    return (
        <SidebarLayout>
            <Head title="Edit GST Master" />
            <div className="p-6 max-w-3xl mx-auto">
                <div className="mb-6 flex justify-between items-center">
                    <h1 className="text-3xl font-bold text-gray-900 dark:text-white">Edit GST Master</h1>
                    <Link href={route('gst-masters.index')} className="text-primary-600">Back</Link>
                </div>
                <form onSubmit={submit} className="bg-white dark:bg-gray-800 p-6 rounded-lg border space-y-4">
                    <div>
                        <label className="block text-sm font-medium mb-1">Tax Name *</label>
                        <input value={data.tax_name} onChange={(e) => setData('tax_name', e.target.value)} className="w-full rounded-md border-gray-300 dark:bg-gray-900 dark:border-gray-700" required />
                        {errors.tax_name && <p className="text-red-600 text-sm">{errors.tax_name}</p>}
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Classification *</label>
                        <select
                            value={data.classification}
                            onChange={(e) => {
                                const value = e.target.value;
                                setData((prev) => ({
                                    ...prev,
                                    classification: value,
                                    ...(ZERO_CLASSIFICATIONS.includes(value)
                                        ? { gst_percentage: '0', cgst_percentage: '0', sgst_percentage: '0', igst_percentage: '0' }
                                        : {}),
                                }));
                            }}
                            className="w-full rounded-md border-gray-300 dark:bg-gray-900 dark:border-gray-700"
                        >
                            {classifications.map((c) => <option key={c} value={c}>{c}</option>)}
                        </select>
                    </div>
                    {['gst_percentage', 'cgst_percentage', 'sgst_percentage', 'igst_percentage'].map((field) => (
                        <div key={field}>
                            <label className="block text-sm font-medium mb-1">{field.replace('_percentage', '').toUpperCase()} %</label>
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                max="100"
                                disabled={isZeroTax}
                                value={data[field]}
                                onChange={(e) => setData(field, e.target.value)}
                                className="w-full rounded-md border-gray-300 dark:bg-gray-900 dark:border-gray-700 disabled:opacity-60"
                            />
                        </div>
                    ))}
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} />
                        Active
                    </label>
                    <button disabled={processing} className="bg-primary-600 text-white px-4 py-2 rounded-lg">Update</button>
                </form>
            </div>
        </SidebarLayout>
    );
}
