import { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { route } from '@/utils/route';
import { PlusIcon } from '@heroicons/react/24/outline';

export default function Index({ companies, filters = {}, flash }) {
    const [search, setSearch] = useState(filters.search || '');
    const [status, setStatus] = useState(filters.status || '');

    useEffect(() => {
        if (flash?.success) window.showSuccess?.(flash.success);
        if (flash?.error) window.showError?.(flash.error);
    }, [flash]);

    const applyFilters = () => {
        router.get(route('billing-companies.index'), {
            search: search || undefined,
            status: status || undefined,
        }, { preserveState: true, replace: true });
    };

    return (
        <SidebarLayout>
            <Head title="Companies" />
            <div className="p-6">
                <div className="flex flex-col md:flex-row md:items-center md:justify-between mb-6 gap-4">
                    <div>
                        <h1 className="text-3xl font-bold text-gray-900 dark:text-white">Company Master</h1>
                        <p className="text-gray-600 dark:text-gray-400 mt-2">Billing companies for sales invoices only</p>
                    </div>
                    <Link
                        href={route('billing-companies.create')}
                        className="bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 rounded-lg inline-flex items-center"
                    >
                        <PlusIcon className="w-4 h-4 mr-2" />
                        Add Company
                    </Link>
                </div>

                <div className="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 mb-6 flex flex-col sm:flex-row gap-3">
                    <input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        onKeyDown={(e) => e.key === 'Enter' && applyFilters()}
                        placeholder="Search name, GSTIN, email..."
                        className="flex-1 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                    />
                    <select
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                        className="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                    >
                        <option value="">All statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                    <button onClick={applyFilters} className="bg-primary-600 text-white px-4 py-2 rounded-lg">Filter</button>
                </div>

                <div className="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                            <thead className="bg-gray-50 dark:bg-gray-900">
                                <tr>
                                    <th className="px-4 py-3 text-left text-xs font-medium uppercase text-gray-500">Name</th>
                                    <th className="px-4 py-3 text-left text-xs font-medium uppercase text-gray-500">GSTIN</th>
                                    <th className="px-4 py-3 text-left text-xs font-medium uppercase text-gray-500">State</th>
                                    <th className="px-4 py-3 text-left text-xs font-medium uppercase text-gray-500">Status</th>
                                    <th className="px-4 py-3 text-left text-xs font-medium uppercase text-gray-500">Default</th>
                                    <th className="px-4 py-3 text-right text-xs font-medium uppercase text-gray-500">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                {(companies.data || []).map((company) => (
                                    <tr key={company.id}>
                                        <td className="px-4 py-3 text-sm text-gray-900 dark:text-white">{company.name}</td>
                                        <td className="px-4 py-3 text-sm text-gray-600 dark:text-gray-300">{company.gstin || '—'}</td>
                                        <td className="px-4 py-3 text-sm text-gray-600 dark:text-gray-300">
                                            {company.state || '—'}{company.state_code ? ` (${company.state_code})` : ''}
                                        </td>
                                        <td className="px-4 py-3 text-sm">
                                            <button
                                                type="button"
                                                onClick={() => router.patch(route('billing-companies.toggle-status', company.id))}
                                                className={`px-2 py-1 rounded text-xs ${company.is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}`}
                                            >
                                                {company.is_active ? 'Active' : 'Inactive'}
                                            </button>
                                        </td>
                                        <td className="px-4 py-3 text-sm">
                                            {company.is_default ? (
                                                <span className="text-primary-600 font-medium">Default</span>
                                            ) : (
                                                <button
                                                    type="button"
                                                    onClick={() => router.patch(route('billing-companies.make-default', company.id))}
                                                    className="text-sm text-gray-600 hover:text-primary-600"
                                                    disabled={!company.is_active}
                                                >
                                                    Set default
                                                </button>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-sm text-right space-x-3">
                                            <Link href={route('billing-companies.show', company.id)} className="text-primary-600">View</Link>
                                            <Link href={route('billing-companies.edit', company.id)} className="text-primary-600">Edit</Link>
                                            <button
                                                type="button"
                                                className="text-red-600"
                                                onClick={() => confirm(`Delete ${company.name}?`) && router.delete(route('billing-companies.destroy', company.id))}
                                            >
                                                Delete
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {(companies.data || []).length === 0 && (
                        <div className="p-8 text-center text-gray-500">No billing companies found.</div>
                    )}
                </div>

                {companies.links && (
                    <div className="mt-4 flex flex-wrap gap-2">
                        {companies.links.map((link, index) => (
                            <Link
                                key={index}
                                href={link.url || '#'}
                                className={`px-3 py-1 rounded text-sm ${link.active ? 'bg-primary-600 text-white' : 'bg-gray-200 dark:bg-gray-700'} ${!link.url ? 'opacity-50 pointer-events-none' : ''}`}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ))}
                    </div>
                )}
            </div>
        </SidebarLayout>
    );
}
