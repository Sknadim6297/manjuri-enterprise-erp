import { useState } from 'react';
import { router } from '@inertiajs/react';
import { route } from '@/utils/route';

export const formatInr = (value) =>
    new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 }).format(Number(value || 0));

export default function ReportFilters({ filters, filterOptions, targetRoute, extra = {} }) {
    const [fy, setFy] = useState(filters.financial_year || '');
    const [dateFrom, setDateFrom] = useState(filters.date_from || '');
    const [dateTo, setDateTo] = useState(filters.date_to || '');
    const [categoryId, setCategoryId] = useState(filters.category_id || '');
    const [customerId, setCustomerId] = useState(filters.customer_id || '');
    const [vendorId, setVendorId] = useState(filters.vendor_id || '');
    const [companyId, setCompanyId] = useState(filters.company_id || '');
    const [gstClassification, setGstClassification] = useState(filters.gst_classification || '');

    const showCompanyFilter = targetRoute.includes('sales') || targetRoute === 'reports.sales'
        || targetRoute.includes('monthly-sales') || targetRoute === 'reports.gst' || targetRoute === 'reports.ledger';

    const apply = (e) => {
        e.preventDefault();
        router.get(route(targetRoute), {
            financial_year: fy,
            date_from: dateFrom,
            date_to: dateTo,
            category_id: categoryId || undefined,
            customer_id: customerId || undefined,
            vendor_id: vendorId || undefined,
            company_id: companyId || undefined,
            gst_classification: gstClassification || undefined,
            ...extra,
        }, { preserveState: true, replace: true });
    };

    return (
        <form onSubmit={apply} className="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <label className="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">Financial Year</label>
                <select value={fy} onChange={(e) => setFy(e.target.value)} className="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700">
                    {(filterOptions.financial_years || []).map((year) => (
                        <option key={year} value={year}>{year}</option>
                    ))}
                </select>
            </div>
            <div>
                <label className="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">Date From</label>
                <input type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} className="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700" />
            </div>
            <div>
                <label className="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">Date To</label>
                <input type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} className="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700" />
            </div>
            <div>
                <label className="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">Category</label>
                <select value={categoryId} onChange={(e) => setCategoryId(e.target.value)} className="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700">
                    <option value="">All</option>
                    {(filterOptions.categories || []).map((c) => (
                        <option key={c.id} value={c.id}>{c.name}</option>
                    ))}
                </select>
            </div>
            {targetRoute.includes('sales') || targetRoute === 'reports.sales' ? (
                <div>
                    <label className="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">Customer</label>
                    <select value={customerId} onChange={(e) => setCustomerId(e.target.value)} className="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700">
                        <option value="">All</option>
                        {(filterOptions.customers || []).map((c) => (
                            <option key={c.id} value={c.id}>{c.name}</option>
                        ))}
                    </select>
                </div>
            ) : null}
            {showCompanyFilter ? (
                <div>
                    <label className="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">Billing Company</label>
                    <select value={companyId} onChange={(e) => setCompanyId(e.target.value)} className="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700">
                        <option value="">All Companies</option>
                        {(filterOptions.billing_companies || []).map((c) => (
                            <option key={c.id} value={c.id}>{c.name}{c.is_default ? ' (Default)' : ''}</option>
                        ))}
                    </select>
                </div>
            ) : null}
            {targetRoute.includes('purchase') ? (
                <div>
                    <label className="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">Vendor</label>
                    <select value={vendorId} onChange={(e) => setVendorId(e.target.value)} className="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700">
                        <option value="">All</option>
                        {(filterOptions.vendors || []).map((v) => (
                            <option key={v.id} value={v.id}>{v.name}</option>
                        ))}
                    </select>
                </div>
            ) : null}
            <div>
                <label className="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">GST Classification</label>
                <select value={gstClassification} onChange={(e) => setGstClassification(e.target.value)} className="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700">
                    <option value="">All</option>
                    <option value="taxable">Taxable</option>
                    <option value="exempted">Exempted</option>
                    <option value="nil_rated">Nil Rated</option>
                    <option value="non_gst">Non-GST</option>
                </select>
            </div>
            <div className="flex items-end">
                <button type="submit" className="px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700">Apply Filters</button>
            </div>
        </form>
    );
}