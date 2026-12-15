import { Head } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import ReportFilters, { formatInr } from '@/Components/Reports/ReportFilters';
import { route } from '@/utils/route';

export default function Purchase({ filters, filterOptions, rows = [], subtotals = {}, grand = {} }) {
    const exportExcel = () => {
        window.location.href = `${route('reports.purchase.export')}?${new URLSearchParams(filters)}`;
    };

    return (
        <SidebarLayout>
            <Head title="Purchase Summary" />
            <div className="p-6 space-y-6">
                <div className="flex justify-between items-center">
                    <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Purchase Summary</h1>
                    <button type="button" onClick={exportExcel} className="px-3 py-2 bg-primary-600 text-white rounded-lg text-sm">Export Excel</button>
                </div>
                <ReportFilters filters={filters} filterOptions={filterOptions} targetRoute="reports.purchase" />
                <div className="bg-white dark:bg-gray-800 rounded-xl border dark:border-gray-700 overflow-x-auto">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 dark:bg-gray-900/40 text-left">
                            <tr>
                                <th className="px-3 py-2">Date</th>
                                <th className="px-3 py-2">Supplier Inv.</th>
                                <th className="px-3 py-2">Party</th>
                                <th className="px-3 py-2">Product</th>
                                <th className="px-3 py-2">Taxable</th>
                                <th className="px-3 py-2">GST</th>
                                <th className="px-3 py-2">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row, i) => (
                                <tr key={i} className="border-t dark:border-gray-700">
                                    <td className="px-3 py-2">{row.date}</td>
                                    <td className="px-3 py-2">{row.supplier_invoice_no}</td>
                                    <td className="px-3 py-2">{row.party_name}</td>
                                    <td className="px-3 py-2">{row.product_details}</td>
                                    <td className="px-3 py-2">{formatInr(row.taxable_value)}</td>
                                    <td className="px-3 py-2">{formatInr(row.total_gst)}</td>
                                    <td className="px-3 py-2">{formatInr(row.total_invoice_value)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <div className="p-4 text-sm space-y-1 border-t dark:border-gray-700">
                        <div className="flex justify-between"><span>GST Purchases</span><span>{formatInr(subtotals.gst_purchases)}</span></div>
                        <div className="flex justify-between"><span>Non-GST Purchases</span><span>{formatInr(subtotals.non_gst_purchases)}</span></div>
                        <div className="flex justify-between"><span>Eligible ITC</span><span>{formatInr(subtotals.eligible_itc)}</span></div>
                        <div className="flex justify-between font-semibold"><span>Grand Total</span><span>{formatInr(grand.total_value)}</span></div>
                    </div>
                </div>
            </div>
        </SidebarLayout>
    );
}