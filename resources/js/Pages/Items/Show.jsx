import { Head, Link } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { ArrowLeftIcon, PencilIcon } from '@heroicons/react/24/outline';
import { route } from '@/utils/route';

export default function Show({ item, stockAdjustments = [] }) {
    return (
        <SidebarLayout>
            <Head title={`Item - ${item.name}`} />
            <div className="p-6">
                <div className="mb-6 flex items-center gap-4">
                    <Link href={route('items.index')} className="text-primary-600 hover:text-primary-900 dark:hover:text-primary-400">
                        <ArrowLeftIcon className="w-6 h-6" />
                    </Link>
                    <div>
                        <h1 className="text-3xl font-bold text-gray-900 dark:text-white">{item.name}</h1>
                        <p className="text-gray-600 dark:text-gray-400 mt-1">Code: {item.item_code}</p>
                    </div>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div className="md:col-span-2">
                        <div className="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 shadow-sm p-6">
                            <h2 className="text-xl font-bold text-gray-900 dark:text-white mb-4">Product Details</h2>
                            
                            <div className="space-y-4">
                                <div>
                                    <p className="text-sm text-gray-600 dark:text-gray-400">Item Code</p>
                                    <p className="text-lg font-medium text-gray-900 dark:text-white">{item.item_code}</p>
                                </div>

                                <div>
                                    <p className="text-sm text-gray-600 dark:text-gray-400">Category</p>
                                    <p className="text-lg font-medium text-gray-900 dark:text-white">
                                        {item.category?.name || 'Unassigned'}
                                    </p>
                                </div>

                                <div>
                                    <p className="text-sm text-gray-600 dark:text-gray-400">Name</p>
                                    <p className="text-lg font-medium text-gray-900 dark:text-white">{item.name}</p>
                                </div>

                                {item.description && (
                                    <div>
                                        <p className="text-sm text-gray-600 dark:text-gray-400">Description</p>
                                        <p className="text-lg text-gray-900 dark:text-white whitespace-pre-wrap">{item.description}</p>
                                    </div>
                                )}

                                <div>
                                    <p className="text-sm text-gray-600 dark:text-gray-400">Primary Unit</p>
                                    <p className="text-lg font-medium text-gray-900 dark:text-white">{item.unit_type}</p>
                                </div>

                                <div>
                                    <p className="text-sm text-gray-600 dark:text-gray-400">Current Stock</p>
                                    {(item.stocks || []).length ? item.stocks.map((stock) => (
                                        <p key={stock.id} className="text-lg font-medium text-gray-900 dark:text-white">
                                            {Number(stock.quantity_on_hand || 0).toLocaleString('en-IN')} {stock.unitRef?.name || stock.unit || item.unit_type}
                                        </p>
                                    )) : <p className="text-lg font-medium text-gray-900 dark:text-white">0 {item.unit_type}</p>}
                                </div>

                                <div>
                                    <p className="text-sm text-gray-600 dark:text-gray-400">GST Master / Applicable Rate</p>
                                    <p className="text-lg font-medium text-gray-900 dark:text-white">{item.gstMaster?.tax_name || 'Unassigned'}</p>
                                    <p className="text-sm text-gray-600 dark:text-gray-400">
                                        {item.gstMaster
                                            ? ['exempted', 'exempt', 'nil_rated', 'non_gst'].includes(item.gstMaster.classification)
                                                ? item.gstMaster.classification.replaceAll('_', ' ')
                                                : `${Number(item.gstMaster.igst_percentage ?? item.gstMaster.gst_percentage ?? item.gst_percentage ?? 0)}% GST`
                                            : `${item.gst_percentage || 0}%`}
                                    </p>
                                </div>

                                <div>
                                    <p className="text-sm text-gray-600 dark:text-gray-400">Status</p>
                                    <span className={`inline-flex px-3 py-1 rounded-full text-sm font-semibold mt-1 ${
                                        item.is_active
                                            ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200'
                                            : 'bg-gray-100 text-gray-800 dark:bg-gray-900 dark:text-gray-200'
                                    }`}>
                                        {item.is_active ? 'Active' : 'Inactive'}
                                    </span>
                                </div>
                            </div>

                            <div className="mt-6 pt-6 border-t border-gray-200 dark:border-gray-700">
                                <Link href={route('items.edit', item.id)} className="inline-flex items-center gap-2 px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700">
                                    <PencilIcon className="w-4 h-4" />
                                    Edit Item
                                </Link>
                            </div>
                        </div>
                    </div>

                    <div className="space-y-4">
                        <div className="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 shadow-sm p-6">
                            <h3 className="text-lg font-bold text-gray-900 dark:text-white mb-3">Created Info</h3>
                            <p className="text-sm text-gray-600 dark:text-gray-400">By: {item.creator?.name || 'System'}</p>
                            <p className="text-sm text-gray-600 dark:text-gray-400">On: {new Date(item.created_at).toLocaleDateString()}</p>
                        </div>

                        {item.updater && (
                            <div className="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 shadow-sm p-6">
                                <h3 className="text-lg font-bold text-gray-900 dark:text-white mb-3">Last Updated</h3>
                                <p className="text-sm text-gray-600 dark:text-gray-400">By: {item.updater?.name || 'System'}</p>
                                <p className="text-sm text-gray-600 dark:text-gray-400">On: {new Date(item.updated_at).toLocaleDateString()}</p>
                            </div>
                        )}
                    </div>
                </div>

                <section className="mt-6 bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 shadow-sm p-6">
                    <h2 className="text-lg font-bold text-gray-900 dark:text-white mb-4">Manual Stock Adjustment History</h2>
                    {stockAdjustments.length ? (
                        <div className="overflow-x-auto">
                            <table className="min-w-full text-sm">
                                <thead><tr className="text-left text-gray-600 dark:text-gray-300"><th className="py-2 pr-4">Date</th><th className="py-2 pr-4">Previous</th><th className="py-2 pr-4">New</th><th className="py-2 pr-4">User</th><th className="py-2">Reason</th></tr></thead>
                                <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                    {stockAdjustments.map((adjustment) => (
                                        <tr key={adjustment.id}>
                                            <td className="py-2 pr-4">{adjustment.created_at ? new Date(adjustment.created_at).toLocaleString() : adjustment.adjustment_date}</td>
                                            <td className="py-2 pr-4">{adjustment.previous_quantity ?? '-'} {adjustment.unit?.name || ''}</td>
                                            <td className="py-2 pr-4">{adjustment.new_quantity ?? '-'} {adjustment.unit?.name || ''}</td>
                                            <td className="py-2 pr-4">{adjustment.authorized_by?.name || 'System'}</td>
                                            <td className="py-2">{adjustment.reason}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : <p className="text-sm text-gray-600 dark:text-gray-400">No manual stock adjustments recorded.</p>}
                </section>
            </div>
        </SidebarLayout>
    );
}
