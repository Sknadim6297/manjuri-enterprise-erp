import { Head, Link, useForm } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { route } from '@/utils/route';

const ZERO_CLASSIFICATIONS = ['exempted', 'exempt', 'nil_rated', 'non_gst'];
const RATE_PRESETS = [5, 12, 18, 28];

export default function Edit({ gstMaster }) {
    const { data, setData, put, processing, errors, setError, clearErrors } = useForm({
        tax_name: gstMaster.tax_name || '',
        classification: gstMaster.classification || 'non_exempted',
        gst_percentage: String(gstMaster.gst_percentage ?? 0),
        cgst_percentage: String(gstMaster.cgst_percentage ?? 0),
        sgst_percentage: String(gstMaster.sgst_percentage ?? 0),
        igst_percentage: String(gstMaster.igst_percentage ?? 0),
        is_active: !!gstMaster.is_active,
    });

    const withGst = !ZERO_CLASSIFICATIONS.includes(data.classification);

    const setApplicability = (value) => {
        clearErrors();
        setData((current) => ({
            ...current,
            classification: value === 'with_gst' ? 'taxable' : 'non_gst',
            gst_percentage: value === 'with_gst' ? '' : '0',
            cgst_percentage: value === 'with_gst' ? '' : '0',
            sgst_percentage: value === 'with_gst' ? '' : '0',
            igst_percentage: value === 'with_gst' ? '' : '0',
        }));
    };

    const submit = (e) => {
        e.preventDefault();
        clearErrors();
        if (withGst) {
            const rates = ['cgst_percentage', 'sgst_percentage', 'igst_percentage'];
            let invalid = false;
            rates.forEach((field) => {
                const value = data[field];
                if (value === '' || !Number.isFinite(Number(value)) || Number(value) < 0 || Number(value) > 100) {
                    setError(field, 'Enter a GST rate between 0 and 100.');
                    invalid = true;
                }
            });
            if (!invalid && Number(data.igst_percentage) <= 0) {
                setError('igst_percentage', 'Taxable products must have a positive GST rate.');
                invalid = true;
            }
            if (!invalid && Math.abs(Number(data.cgst_percentage) + Number(data.sgst_percentage) - Number(data.igst_percentage)) > 0.001) {
                setError('igst_percentage', 'IGST must equal CGST plus SGST.');
                invalid = true;
            }
            if (invalid) return;
        }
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
                        <label className="block text-sm font-medium mb-1">GST Applicability *</label>
                        <select
                            value={withGst ? 'with_gst' : 'non_gst'}
                            onChange={(e) => setApplicability(e.target.value)}
                            className="w-full rounded-md border-gray-300 dark:bg-gray-900 dark:border-gray-700"
                        >
                            <option value="with_gst">With GST</option>
                            <option value="non_gst">Non-GST</option>
                        </select>
                    </div>
                    {!withGst && (
                        <div>
                            <label className="block text-sm font-medium mb-1">Tax Classification *</label>
                            <select value={data.classification} onChange={(e) => setData('classification', e.target.value)} className="w-full rounded-md border-gray-300 dark:bg-gray-900 dark:border-gray-700">
                                <option value="non_gst">Non-GST</option>
                                <option value="nil_rated">Nil Rated</option>
                                <option value="exempted">Exempted</option>
                            </select>
                        </div>
                    )}
                    {withGst && (
                        <>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                {['cgst_percentage', 'sgst_percentage', 'igst_percentage'].map((field) => (
                                    <div key={field}>
                                        <label className="block text-sm font-medium mb-1">{field.replace('_percentage', '').toUpperCase()} (%) *</label>
                                        <input type="number" step="0.01" min="0" max="100" required value={data[field]} onChange={(e) => { setData(field, e.target.value); clearErrors(field); }} className="w-full rounded-md border-gray-300 dark:bg-gray-900 dark:border-gray-700" />
                                        {errors[field] && <p className="mt-1 text-sm text-red-600">{errors[field]}</p>}
                                    </div>
                                ))}
                            </div>
                            <div className="flex flex-wrap items-center gap-2 text-sm">
                                <span className="font-medium">Presets:</span>
                                {RATE_PRESETS.map((rate) => (
                                    <button key={rate} type="button" onClick={() => {
                                        const half = String(rate / 2);
                                        setData((current) => ({ ...current, cgst_percentage: half, sgst_percentage: half, igst_percentage: String(rate), gst_percentage: String(rate) }));
                                        clearErrors();
                                    }} className="rounded border border-gray-300 px-2 py-1 hover:bg-gray-50 dark:border-gray-600 dark:hover:bg-gray-700">{rate}%</button>
                                ))}
                            </div>
                        </>
                    )}
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} />
                        Active
                    </label>
                    <button disabled={processing} className="bg-primary-600 text-white px-4 py-2 rounded-lg">{processing ? 'Saving...' : 'Update'}</button>
                </form>
            </div>
        </SidebarLayout>
    );
}
