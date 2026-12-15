import { Head } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import ReportFilters, { formatInr } from '@/Components/Reports/ReportFilters';
import { route } from '@/utils/route';

export default function Gst({ filters, filterOptions, summary = {} }) {
    return (
        <SidebarLayout>
            <Head title="GST Summary" />
            <div className="p-6 space-y-6">
                <div className="flex justify-between items-center">
                    <h1 className="text-2xl font-bold text-gray-900 dark:text-white">GST Summary</h1>
                    <button
                        type="button"
                        onClick={() => { window.location.href = `${route('reports.gst.export')}?${new URLSearchParams(filters)}`; }}
                        className="px-3 py-2 bg-primary-600 text-white rounded-lg text-sm"
                    >
                        Export Excel
                    </button>
                </div>
                <ReportFilters filters={filters} filterOptions={filterOptions} targetRoute="reports.gst" />
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    {[
                        ['Output GST', summary.output_gst],
                        ['Purchase GST', summary.purchase_gst],
                        ['Eligible ITC', summary.eligible_itc],
                        ['Ineligible ITC', summary.ineligible_itc],
                    ].map(([label, val]) => (
                        <div key={label} className="bg-white dark:bg-gray-800 rounded-xl border dark:border-gray-700 p-4">
                            <p className="text-sm text-gray-500">{label}</p>
                            <p className="text-xl font-bold">{formatInr(val)}</p>
                        </div>
                    ))}
                </div>
                <Section title="HSN-wise Summary">
                    <SimpleTable
                        headers={['HSN', 'Rate', 'Taxable', 'CGST', 'SGST', 'IGST', 'Total GST']}
                        rows={(summary.hsn_summary || []).map((r) => [r.hsn, r.rate, r.taxable, r.cgst, r.sgst, r.igst, r.total_gst])}
                    />
                </Section>
                <Section title="Rate-wise Summary">
                    <SimpleTable
                        headers={['Rate', 'Taxable', 'GST']}
                        rows={(summary.rate_summary || []).map((r) => [r.rate, r.taxable, r.gst])}
                    />
                </Section>
            </div>
        </SidebarLayout>
    );
}

function Section({ title, children }) {
    return (
        <div className="bg-white dark:bg-gray-800 rounded-xl border dark:border-gray-700 p-4">
            <h2 className="font-semibold mb-3">{title}</h2>
            {children}
        </div>
    );
}

function SimpleTable({ headers, rows }) {
    return (
        <div className="overflow-x-auto">
            <table className="min-w-full text-sm">
                <thead>
                    <tr className="text-left border-b dark:border-gray-700">
                        {headers.map((h) => <th key={h} className="py-2 pr-3">{h}</th>)}
                    </tr>
                </thead>
                <tbody>
                    {rows.length === 0 ? (
                        <tr><td colSpan={headers.length} className="py-3 text-gray-500">No data</td></tr>
                    ) : rows.map((row, i) => (
                        <tr key={i} className="border-b dark:border-gray-700">
                            {row.map((cell, j) => (
                                <td key={j} className="py-2 pr-3">
                                    {typeof cell === 'number' && j > 0 ? formatInr(cell) : cell}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}