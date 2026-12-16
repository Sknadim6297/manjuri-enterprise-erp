import { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import Pagination from '@/Components/Pagination';
import { route } from '@/utils/route';

export default function Index({ gstMasters, flash, filters, classifications = [] }) {
    const [searchTerm, setSearchTerm] = useState(filters?.search || '');

    useEffect(() => {
        if (flash?.success) window.showSuccess?.(flash.success);
        if (flash?.error) window.showError?.(flash.error);
    }, [flash]);

    return (
        <SidebarLayout>
            <Head title="GST Master" />
            <div className="p-6 max-w-7xl mx-auto">
                <div className="flex items-center justify-between mb-6">
                    <div>
                        <h1 className="text-3xl font-bold text-gray-900 dark:text-white">GST Master</h1>
                        <p className="text-gray-600 dark:text-gray-400 mt-2">Configure GST classifications and rates</p>
                    </div>
                    <Link href={route('gst-masters.create')} className="bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 rounded-lg">
                        Add GST
                    </Link>
                </div>

                <div className="mb-4 flex gap-2 flex-wrap">
                    <input
                        value={searchTerm}
                        onChange={(e) => setSearchTerm(e.target.value)}
                        onKeyDown={(e) => e.key === 'Enter' && router.get(route('gst-masters.index'), { search: searchTerm }, { preserveState: true })}
                        placeholder="Search..."
                        className="px-4 py-2 border border-gray-300 dark:border-gray-700 dark:bg-gray-900 rounded-md"
                    />
                    <select
                        value={filters?.classification || ''}
                        onChange={(e) => router.get(route('gst-masters.index'), { ...filters, classification: e.target.value || undefined }, { preserveState: true })}
                        className="px-3 py-2 border border-gray-300 dark:border-gray-700 dark:bg-gray-900 rounded-md"
                    >
                        <option value="">All classifications</option>
                        {classifications.map((c) => (
                            <option key={c} value={c}>{c}</option>
                        ))}
                    </select>
                    <button
                        onClick={() => router.get(route('gst-masters.index'), { search: searchTerm }, { preserveState: true })}
                        className="bg-primary-600 text-white px-4 py-2 rounded-lg"
                    >
                        Search
                    </button>
                </div>

                <div className="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-x-auto">
                    <table className="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead className="bg-gray-50 dark:bg-gray-900">
                            <tr>
                                <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tax Name</th>
                                <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Classification</th>
                                <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">GST%</th>
                                <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">CGST%</th>
                                <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">SGST%</th>
                                <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">IGST%</th>
                                <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Configuration</th>
                                <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                                <th className="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                            {gstMasters.data.map((row) => (
                                <tr key={row.id}>
                                    <td className="px-4 py-3 text-sm text-gray-900 dark:text-white">{row.tax_name}</td>
                                    <td className="px-4 py-3 text-sm">{row.classification}</td>
                                    <td className="px-4 py-3 text-sm">{row.gst_percentage}</td>
                                    <td className="px-4 py-3 text-sm">{row.cgst_percentage}</td>
                                    <td className="px-4 py-3 text-sm">{row.sgst_percentage}</td>
                                    <td className="px-4 py-3 text-sm">{row.igst_percentage}</td>
                                    <td className="px-4 py-3 text-sm">
                                        {row.configuration_valid
                                            ? <span className="text-green-700 dark:text-green-300">Valid</span>
                                            : <span className="text-amber-700 dark:text-amber-300">Needs correction</span>}
                                    </td>
                                    <td className="px-4 py-3 text-sm">
                                        <button
                                            onClick={() => router.patch(route('gst-masters.toggle-status', row.id))}
                                            className={`px-2 py-1 rounded text-xs ${row.is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}`}
                                        >
                                            {row.is_active ? 'Active' : 'Inactive'}
                                        </button>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-right space-x-2">
                                        <Link href={route('gst-masters.show', row.id)} className="text-primary-600">View</Link>
                                        <Link href={route('gst-masters.edit', row.id)} className="text-primary-600">Edit</Link>
                                        <button
                                            onClick={() => confirm('Delete this GST master?') && router.delete(route('gst-masters.destroy', row.id))}
                                            className="text-red-600"
                                        >
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <div className="mt-4"><Pagination links={gstMasters.links} /></div>
            </div>
        </SidebarLayout>
    );
}
