import { Head } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import ReportFilters from '@/Components/Reports/ReportFilters';
import { route } from '@/utils/route';

export default function Stock({ filters, filterOptions, rows = [] }) {
    return (
        <SidebarLayout>
            <Head title="Stock Report" />
            <div className="p-6 space-y-6">
                <div className="flex justify-between items-center">
                    <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Stock Report (Unit-wise)</h1>
                    <button
                        type="button"
                        onClick={() => { window.location.href = `${route('reports.stock.export')}?${new URLSearchParams(filters)}`; }}
                        className="px-3 py-2 bg-primary-600 text-white rounded-lg text-sm"
                    >
                        Export Excel
                    </button>
                </div>
                <ReportFilters filters={filters} filterOptions={filterOptions} targetRoute="reports.stock" />
                <div className="bg-white dark:bg-gray-800 rounded-xl border dark:border-gray-700 overflow-x-auto">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 dark:bg-gray-900/40 text-left">
                            <tr>
                                <th className="px-3 py-2">Product</th>
                                <th className="px-3 py-2">Category</th>
                                <th className="px-3 py-2">Unit</th>
                                <th className="px-3 py-2">Opening</th>
                                <th className="px-3 py-2">IN</th>
                                <th className="px-3 py-2">OUT</th>
                                <th className="px-3 py-2">On Hand</th>
                                <th className="px-3 py-2">Reorder</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row, i) => (
                                <tr key={i} className="border-t dark:border-gray-700">
                                    <td className="px-3 py-2">{row.product}</td>
                                    <td className="px-3 py-2">{row.category}</td>
                                    <td className="px-3 py-2">{row.unit}</td>
                                    <td className="px-3 py-2">{row.opening_stock}</td>
                                    <td className="px-3 py-2">{row.stock_in}</td>
                                    <td className="px-3 py-2">{row.stock_out}</td>
                                    <td className="px-3 py-2">{row.quantity_on_hand}</td>
                                    <td className="px-3 py-2">{row.reorder_level}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </SidebarLayout>
    );
}