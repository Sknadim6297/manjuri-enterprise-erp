import { Head, Link, useForm } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { ArrowLeftIcon } from '@heroicons/react/24/outline';
import { route } from '@/utils/route';

export default function PurchaseReturn({ purchaseBill, lines = [], flash }) {
    const defaultDate = new Date().toISOString().split('T')[0];

    const { data, setData, post, processing, errors } = useForm({
        debit_note_date: defaultDate,
        notes: '',
        return_items: (lines || []).map((line) => ({
            purchase_bill_item_id: String(line.id),
            quantity_returned: '',
        })),
    });

    const updateRow = (index, value) => {
        const rows = [...data.return_items];
        rows[index] = { ...rows[index], quantity_returned: value };
        setData('return_items', rows);
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route('purchase-bills.return.store', purchaseBill.id), {
            transform: (form) => ({
                debit_note_date: form.debit_note_date,
                notes: form.notes,
                return_items: (form.return_items || [])
                    .filter((row) => parseFloat(row.quantity_returned) > 0)
                    .map((row) => ({
                        purchase_bill_item_id: row.purchase_bill_item_id,
                        quantity_returned: row.quantity_returned,
                    })),
            }),
        });
    };

    return (
        <SidebarLayout>
            <Head title={`Purchase Return — ${purchaseBill.po_number}`} />
            <div className="p-6 max-w-4xl">
                <div className="flex items-center mb-6">
                    <Link href={route('purchase-bills.show', purchaseBill.id)} className="mr-4 text-gray-600 hover:text-gray-800">
                        <ArrowLeftIcon className="w-6 h-6" />
                    </Link>
                    <div>
                        <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Purchase Return / Debit Note</h1>
                        <p className="text-sm text-gray-600 dark:text-gray-400">
                            Against {purchaseBill.po_number} — {purchaseBill.vendor?.name}
                        </p>
                    </div>
                </div>

                {flash?.success && <div className="mb-4 text-green-700 text-sm">{flash.success}</div>}
                {errors.error && <div className="mb-4 text-red-600 text-sm">{errors.error}</div>}

                <form onSubmit={handleSubmit} className="space-y-6 bg-white dark:bg-gray-800 rounded-lg border p-6">
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label className="block text-sm font-medium mb-1">Debit Note Date</label>
                            <input
                                type="date"
                                value={data.debit_note_date}
                                onChange={(e) => setData('debit_note_date', e.target.value)}
                                className="w-full rounded-md border-gray-300 dark:bg-gray-900"
                                required
                            />
                        </div>
                        <div>
                            <label className="block text-sm font-medium mb-1">Notes</label>
                            <input
                                type="text"
                                value={data.notes}
                                onChange={(e) => setData('notes', e.target.value)}
                                className="w-full rounded-md border-gray-300 dark:bg-gray-900"
                            />
                        </div>
                    </div>

                    <table className="min-w-full text-sm">
                        <thead>
                            <tr className="text-left border-b">
                                <th className="py-2">Product</th>
                                <th className="py-2">Purchased</th>
                                <th className="py-2">Returned</th>
                                <th className="py-2">Returnable</th>
                                <th className="py-2">Qty returning</th>
                            </tr>
                        </thead>
                        <tbody>
                            {(lines || []).map((line, index) => (
                                <tr key={line.id} className="border-b border-gray-100">
                                    <td className="py-2">{line.product_name}</td>
                                    <td className="py-2">{line.quantity}</td>
                                    <td className="py-2">{line.quantity_returned_prior}</td>
                                    <td className="py-2">{line.quantity_returnable}</td>
                                    <td className="py-2">
                                        {parseFloat(line.quantity_returnable) > 0 ? (
                                            <input
                                                type="number"
                                                min="0"
                                                max={line.quantity_returnable}
                                                step="0.001"
                                                value={data.return_items[index]?.quantity_returned ?? ''}
                                                onChange={(e) => updateRow(index, e.target.value)}
                                                className="w-28 rounded-md border-gray-300 dark:bg-gray-900"
                                            />
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    <div className="flex justify-end gap-3">
                        <Link href={route('purchase-bills.show', purchaseBill.id)} className="px-4 py-2 bg-gray-500 text-white rounded-lg">
                            Cancel
                        </Link>
                        <button type="submit" disabled={processing} className="px-4 py-2 bg-primary-600 text-white rounded-lg disabled:opacity-50">
                            {processing ? 'Saving...' : 'Create Debit Note'}
                        </button>
                    </div>
                </form>
            </div>
        </SidebarLayout>
    );
}