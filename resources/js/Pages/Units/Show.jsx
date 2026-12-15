import { Head, Link } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { route } from '@/utils/route';

export default function Show({ unit }) {
    return (
        <SidebarLayout>
            <Head title={`Unit: ${unit.name}`} />
            <div className="p-6 max-w-3xl mx-auto">
                <div className="mb-6 flex items-center justify-between">
                    <h1 className="text-3xl font-bold text-gray-900 dark:text-white">{unit.name}</h1>
                    <div className="space-x-3">
                        <Link href={route('units.edit', unit.id)} className="text-primary-600">Edit</Link>
                        <Link href={route('units.index')} className="text-primary-600">Back</Link>
                    </div>
                </div>
                <div className="bg-white dark:bg-gray-800 p-6 rounded-lg border border-gray-200 dark:border-gray-700 space-y-3 text-sm">
                    <p><span className="font-medium">Code:</span> {unit.code || '-'}</p>
                    <p><span className="font-medium">Allows decimal:</span> {unit.allows_decimal ? 'Yes' : 'No'}</p>
                    <p><span className="font-medium">Status:</span> {unit.is_active ? 'Active' : 'Inactive'}</p>
                    <p><span className="font-medium">Categories:</span> {(unit.categories || []).map((c) => c.name).join(', ') || '-'}</p>
                </div>
            </div>
        </SidebarLayout>
    );
}
