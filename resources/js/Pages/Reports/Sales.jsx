import { Head } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import ReportFilters, { formatInr } from '@/Components/Reports/ReportFilters';
import { route } from '@/utils/route';

export default function Sales({ filters, filterOptions, rows = [], subtotals = {}, grand = {} }) {
    const exportUrl = () => {
        const q = new URLSearchParams(filters);
        window.location.href = `${route('reports.sales.export')}?${q.toString()}`;
    };
    const exportPdf = () => {
        const q = new URLSearchParams({ ...filters, format: 'pdf' });
        window.location.href = `${route('reports.sales.export')}?${q.toString()}`;
    };

    return (
        <SidebarLayout>
            <Head title="Sales Summary" />
            <div className="p-6 space-y-6">
                <PageHeader title="Sales Summary" onExport={exportUrl} onPdf={exportPdf} />
                <ReportFilters filters={filters} filterOptions={filterOptions} targetRoute="reports.sales" />
                <SummaryTable
                    rows={rows}
                    columns={[
                        ['date', 'Date'], ['invoice_no', 'Invoice'], ['company_name', 'Company'], ['party_name', 'Party'], ['product_details', 'Product'],
                        ['taxable_amount', 'Taxable'], ['total_gst', 'GST'], ['total_value', 'Total'],
                    ]}
                    subtotals={[
                        ['GST Sales', subtotals.gst_sales],
                        ['Non-GST Sales', subtotals.non_gst_sales],
                        ['Grand Total', grand.total_value],
                    ]}
                />
            </div>
        </SidebarLayout>
    );
}

function PageHeader({ title, onExport, onPdf }) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <h1 className="text-2xl font-bold text-gray-900 dark:text-white">{title}</h1>
            <div className="flex gap-2">
                <button type="button" onClick={onPdf} className="px-3 py-2 text-sm border rounded-lg dark:border-gray-600">PDF</button>
                <button type="button" onClick={onExport} className="px-3 py-2 text-sm bg-primary-600 text-white rounded-lg">Export Excel</button>
            </div>
        </div>
    );
}

function SummaryTable({ rows, columns, subtotals }) {
    return (
        <div className="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-x-auto">
            <table className="min-w-full text-sm">
                <thead className="bg-gray-50 dark:bg-gray-900/40 text-left">
                    <tr>
                        {columns.map(([key, label]) => (
                            <th key={key} className="px-3 py-2 font-medium">{label}</th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, idx) => (
                        <tr key={idx} className="border-t dark:border-gray-700">
                            {columns.map(([key]) => (
                                <td key={key} className="px-3 py-2">
                                    {['taxable_amount', 'total_gst', 'total_value'].includes(key) ? formatInr(row[key]) : row[key]}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
            <div className="p-4 border-t dark:border-gray-700 grid grid-cols-1 sm:grid-cols-3 gap-2 text-sm">
                {subtotals.map(([label, value]) => (
                    <SummaryLine key={label} label={label} value={value} />
                ))}
            </div>
        </div>
    );
}

function SummaryLine({ label, value }) {
    return (
        <div className="flex justify-between">
            <span className="text-gray-500">{label}</span>
            <span className="font-semibold">{formatInr(value)}</span>
        </div>
    );
}