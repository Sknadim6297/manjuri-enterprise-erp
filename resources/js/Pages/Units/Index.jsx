import { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import Pagination from '@/Components/Pagination';
import { route } from '@/utils/route';

export default function Index({ units, flash, filters }) {
    const [searchTerm, setSearchTerm] = useState(filters?.search || '');

    useEffect(() => {
        if (flash?.success) window.showSuccess?.(flash.success);
        if (flash?.error) window.showError?.(flash.error);
    }, [flash]);

    const handleSearch = () => {
        router.get(route('units.index'), { search: searchTerm }, { preserveState: true, replace: true });
    };

    return (
        <SidebarLayout>
            <Head title="Units" />
            <div className="p-6 max-w-7xl mx-auto">
                <div className="flex items-center justify-between mb-6">
                    <div>
                        <h1 className="text-3xl font-bold text-gray-900 dark:text-white">Unit Master</h1>
                        <p className="text-gray-600 dark:text-gray-400 mt-2">Manage units and category mapping</p>
                    </div>
                    <Link href={route('units.create')} className="bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 rounded-lg">
                        Add Unit
                    </Link>
                </div>

                <div className="mb-4 flex gap-2">
                    <input
                        value={searchTerm}
                        onChange={(e) => setSearchTerm(e.target.value)}
                        onKeyDown={(e) => e.key === 'Enter' && handleSearch()}
                        placeholder="Search units..."
                        className="px-4 py-2 border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                    />
                    <button onClick={handleSearch} className="bg-primary-600 text-white px-4 py-2 rounded-lg">Search</button>
                </div>

                <div className="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">
                    <table className="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead className="bg-gray-50 dark:bg-gray-900">
                            <tr>
                                <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Name</th>
                                <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Code</th>
                                <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Decimal</th>
                                <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Categories</th>
                                <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                                <th className="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                            {units.data.map((unit) => (
                                <tr key={unit.id}>
                                    <td className="px-4 py-3 text-sm text-gray-900 dark:text-white">{unit.name}</td>
                                    <td className="px-4 py-3 text-sm text-gray-600 dark:text-gray-300">{unit.code || '-'}</td>
                                    <td className="px-4 py-3 text-sm">{unit.allows_decimal ? 'Yes' : 'No'}</td>
                                    <td className="px-4 py-3 text-sm text-gray-600 dark:text-gray-300">
                                        {(unit.categories || []).map((c) => c.name).join(', ') || '-'}
                                    </td>
                                    <td className="px-4 py-3 text-sm">
                                        <button
                                            onClick={() => router.patch(route('units.toggle-status', unit.id))}
                                            className={`px-2 py-1 rounded text-xs ${unit.is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}`}
                                        >
                                            {unit.is_active ? 'Active' : 'Inactive'}
                                        </button>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-right space-x-2">
                                        <Link href={route('units.show', unit.id)} className="text-primary-600">View</Link>
                                        <Link href={route('units.edit', unit.id)} className="text-primary-600">Edit</Link>
                                        <button
                                            onClick={() => confirm(`Delete ${unit.name}?`) && router.delete(route('units.destroy', unit.id))}
                                            className="text-red-600"
                                        >
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                            ))}
                            {units.data.length === 0 && (
                                <tr>
                                    <td colSpan="6" className="px-4 py-8 text-center text-gray-500">No units found.</td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
                <div className="mt-4">
                    <Pagination links={units.links} />
                </div>
            </div>
        </SidebarLayout>
    );
}
