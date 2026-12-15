import { Head } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import ReportFilters, { formatInr } from '@/Components/Reports/ReportFilters';
import { route } from '@/utils/route';

export default function Monthly({ filters, filterOptions, reportType = 'sales', months = [], totals = {} }) {
    const isSales = reportType === 'sales';
    const exportRoute = isSales ? 'reports.monthly-sales.export' : 'reports.monthly-purchase.export';
    const pageRoute = isSales ? 'reports.monthly-sales' : 'reports.monthly-purchase';

    return (
        <SidebarLayout>
            <Head title={isSales ? 'Monthly Sales' : 'Monthly Purchase'} />
            <div className="p-6 space-y-6">
                <div className="flex justify-between items-center">
                    <h1 className="text-2xl font-bold text-gray-900 dark:text-white">
                        Monthly {isSales ? 'Sales' : 'Purchase'} Summary
                    </h1>
                    <button
                        type="button"
                        onClick={() => { window.location.href = `${route(exportRoute)}?${new URLSearchParams(filters)}`; }}
                        className="px-3 py-2 bg-primary-600 text-white rounded-lg text-sm"
                    >
                        Export Excel
                    </button>
                </div>
                <ReportFilters filters={filters} filterOptions={filterOptions} targetRoute={pageRoute} />
                <div className="bg-white dark:bg-gray-800 rounded-xl border dark:border-gray-700 overflow-x-auto">
                    <table className="min-w-full text-sm">
                        <thead>
                            <tr className="text-left bg-gray-50 dark:bg-gray-900/40">
                                <th className="px-3 py-2">Month</th>
                                <th className="px-3 py-2">GST</th>
                                <th className="px-3 py-2">Non-GST</th>
                                <th className="px-3 py-2">Month Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            {months.map((m) => (
                                <tr key={m.label} className="border-t dark:border-gray-700">
                                    <td className="px-3 py-2 font-medium">{m.label}</td>
                                    <td className="px-3 py-2">{formatInr(m.gst)}</td>
                                    <td className="px-3 py-2">{formatInr(m.non_gst)}</td>
                                    <td className="px-3 py-2">{formatInr(m.month_total)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <div className="p-4 grid sm:grid-cols-2 gap-2 text-sm border-t dark:border-gray-700">
                        <div>Total GST: {formatInr(totals.gst)}</div>
                        <div>Total Non-GST: {formatInr(totals.non_gst)}</div>
                        <div>Total Taxable: {formatInr(totals.taxable)}</div>
                        <div>Total GST Amount: {formatInr(totals.total_gst)}</div>
                        <div className="sm:col-span-2 font-semibold">Grand Total: {formatInr(totals.grand_total)}</div>
                    </div>
                </div>
            </div>
        </SidebarLayout>
    );
}