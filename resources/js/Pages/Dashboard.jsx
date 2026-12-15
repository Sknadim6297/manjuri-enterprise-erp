import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { formatInr } from '@/Components/Reports/ReportFilters';
import { route } from '@/utils/route';

function MiniBarChart({ data, valueKey, colorClass }) {
    const max = Math.max(...data.map((d) => Number(d[valueKey] || 0)), 1);
    return (
        <div className="flex items-end gap-1 h-32 mt-4">
            {data.map((row) => (
                <div key={row.month || row.category} className="flex-1 flex flex-col items-center">
                    <div
                        className={`w-full rounded-t ${colorClass}`}
                        style={{ height: `${(Number(row[valueKey] || 0) / max) * 100}%`, minHeight: row[valueKey] ? '4px' : 0 }}
                        title={`${row.month || row.category}: ${formatInr(row[valueKey])}`}
                    />
                    <span className="text-[9px] mt-1 text-gray-500 dark:text-gray-400 truncate w-full text-center">
                        {(row.month || row.category || '').slice(0, 3)}
                    </span>
                </div>
            ))}
        </div>
    );
}

export default function Dashboard({
    filters = {},
    financialYearOptions = [],
    cards = {},
    recentSales = [],
    recentPurchases = [],
    lowStock = [],
    charts = {},
}) {
    const [fy, setFy] = useState(filters.financial_year || '');
    const [dateFrom, setDateFrom] = useState(filters.date_from || '');
    const [dateTo, setDateTo] = useState(filters.date_to || '');

    const applyFilters = (e) => {
        e.preventDefault();
        router.get(route('dashboard'), { financial_year: fy, date_from: dateFrom, date_to: dateTo }, { preserveState: true, replace: true });
    };

    const cardItems = [
        { label: 'Total Sales', value: cards.total_sales },
        { label: 'Total Purchases', value: cards.total_purchases },
        { label: 'GST Sales', value: cards.gst_sales },
        { label: 'Non-GST Sales', value: cards.non_gst_sales },
        { label: 'GST Purchases', value: cards.gst_purchases },
        { label: 'Non-GST Purchases', value: cards.non_gst_purchases },
        { label: 'Total Receivable', value: cards.total_receivable },
        { label: 'Total Payable', value: cards.total_payable },
        { label: 'Output GST', value: cards.output_gst },
        { label: 'Purchase GST', value: cards.purchase_gst },
        { label: 'Eligible ITC', value: cards.eligible_itc },
    ];

    const monthly = charts.monthly_sales_vs_purchase || [];

    return (
        <SidebarLayout>
            <Head title="Dashboard" />
            <div className="p-6 space-y-6">
                <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold text-gray-900 dark:text-white">Dashboard</h1>
                        <p className="text-gray-600 dark:text-gray-400 mt-1">Live business metrics from your transactions</p>
                    </div>
                    <div className="flex gap-2">
                        <Link href={route('billing.create')} className="px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 text-sm font-medium">New Sale</Link>
                        <Link href={route('purchase-bills.create')} className="px-4 py-2 bg-secondary-600 text-white rounded-lg hover:bg-secondary-700 text-sm font-medium">New Purchase</Link>
                        <Link href={route('reports.index')} className="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm">Reports</Link>
                    </div>
                </div>

                <form onSubmit={applyFilters} className="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label className="block text-sm font-medium mb-1">Financial Year</label>
                        <select value={fy} onChange={(e) => setFy(e.target.value)} className="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700">
                            {financialYearOptions.map((year) => (
                                <option key={year} value={year}>{year}</option>
                            ))}
                        </select>
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Date From</label>
                        <input type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} className="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700" />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Date To</label>
                        <input type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} className="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700" />
                    </div>
                    <div className="flex items-end">
                        <button type="submit" className="px-4 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg">Apply</button>
                    </div>
                </form>

                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                    {cardItems.map((card) => (
                        <div key={card.label} className="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                            <p className="text-sm text-gray-500 dark:text-gray-400">{card.label}</p>
                            <p className="text-2xl font-bold text-gray-900 dark:text-white mt-1">{formatInr(card.value)}</p>
                        </div>
                    ))}
                </div>

                <div className="grid grid-cols-1 xl:grid-cols-2 gap-6">
                    <div className="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                        <h2 className="font-semibold text-gray-900 dark:text-white">Monthly Sales vs Purchase (FY)</h2>
                        <div className="grid grid-cols-2 gap-4">
                            <div>
                                <p className="text-xs text-gray-500 mb-1">Sales</p>
                                <MiniBarChart data={monthly} valueKey="sales" colorClass="bg-green-500" />
                            </div>
                            <div>
                                <p className="text-xs text-gray-500 mb-1">Purchases</p>
                                <MiniBarChart data={monthly} valueKey="purchases" colorClass="bg-secondary-500" />
                            </div>
                        </div>
                    </div>
                    <div className="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                        <h2 className="font-semibold text-gray-900 dark:text-white mb-2">Category-wise Sales</h2>
                        <MiniBarChart data={charts.category_sales || []} valueKey="amount" colorClass="bg-primary-500" />
                    </div>
                    <div className="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                        <h2 className="font-semibold text-gray-900 dark:text-white mb-2">Category-wise Purchase</h2>
                        <MiniBarChart data={charts.category_purchases || []} valueKey="amount" colorClass="bg-secondary-500" />
                    </div>
                    <div className="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                        <h2 className="font-semibold text-gray-900 dark:text-white mb-2">Feed / Fish / Badam Stock</h2>
                        <div className="space-y-3 max-h-64 overflow-y-auto text-sm">
                            {(charts.stock_overview || []).map((block) => (
                                <div key={block.category}>
                                    <p className="font-medium text-gray-800 dark:text-gray-200">{block.category}</p>
                                    {block.lines.length === 0 ? (
                                        <p className="text-gray-500 text-xs">No stock lines</p>
                                    ) : (
                                        <ul className="mt-1 space-y-1">
                                            {block.lines.map((line) => (
                                                <li key={`${line.item_name}-${line.unit}`} className="flex justify-between text-gray-600 dark:text-gray-300">
                                                    <span>{line.item_name} ({line.unit})</span>
                                                    <span>{line.quantity}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <DashboardTable title="Recent Sales" rows={recentSales} columns={[
                        { key: 'invoice_date', label: 'Date' },
                        { key: 'invoice_number', label: 'Invoice' },
                        { key: 'customer_name', label: 'Customer' },
                        { key: 'total', label: 'Total', format: formatInr },
                    ]} />
                    <DashboardTable title="Recent Purchases" rows={recentPurchases} columns={[
                        { key: 'po_date', label: 'Date' },
                        { key: 'po_number', label: 'PO' },
                        { key: 'vendor_name', label: 'Vendor' },
                        { key: 'total', label: 'Total', format: formatInr },
                    ]} />
                </div>

                <div className="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                    <h2 className="font-semibold text-gray-900 dark:text-white mb-3">Low Stock (by unit)</h2>
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-gray-500 dark:text-gray-400 border-b dark:border-gray-700">
                                <tr>
                                    <th className="py-2 pr-4">Product</th>
                                    <th className="py-2 pr-4">Category</th>
                                    <th className="py-2 pr-4">Unit</th>
                                    <th className="py-2 pr-4">On Hand</th>
                                    <th className="py-2">Reorder</th>
                                </tr>
                            </thead>
                            <tbody>
                                {lowStock.length === 0 ? (
                                    <tr><td colSpan={5} className="py-4 text-gray-500">No low-stock items</td></tr>
                                ) : lowStock.map((row) => (
                                    <tr key={row.id} className="border-b dark:border-gray-700">
                                        <td className="py-2 pr-4">{row.item_name}</td>
                                        <td className="py-2 pr-4">{row.category || '—'}</td>
                                        <td className="py-2 pr-4">{row.unit}</td>
                                        <td className="py-2 pr-4">{row.quantity_on_hand}</td>
                                        <td className="py-2">{row.reorder_level}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </SidebarLayout>
    );
}

function DashboardTable({ title, rows, columns }) {
    return (
        <div className="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <h2 className="font-semibold text-gray-900 dark:text-white mb-3">{title}</h2>
            <div className="overflow-x-auto">
                <table className="min-w-full text-sm">
                    <thead className="text-left text-gray-500 border-b dark:border-gray-700">
                        <tr>
                            {columns.map((col) => (
                                <th key={col.key} className="py-2 pr-3">{col.label}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 ? (
                            <tr><td colSpan={columns.length} className="py-3 text-gray-500">No records</td></tr>
                        ) : rows.map((row) => (
                            <tr key={row.id} className="border-b dark:border-gray-700">
                                {columns.map((col) => (
                                    <td key={col.key} className="py-2 pr-3">
                                        {col.format ? col.format(row[col.key]) : row[col.key]}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}