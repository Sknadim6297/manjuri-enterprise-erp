import { useForm, Head, Link } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { route } from '@/utils/route';

export default function Create({ categories = [] }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        code: '',
        allows_decimal: true,
        is_active: true,
        category_ids: [],
    });

    const toggleCategory = (id) => {
        const next = data.category_ids.includes(id)
            ? data.category_ids.filter((x) => x !== id)
            : [...data.category_ids, id];
        setData('category_ids', next);
    };

    const submit = (e) => {
        e.preventDefault();
        post(route('units.store'));
    };

    return (
        <SidebarLayout>
            <Head title="Create Unit" />
            <div className="p-6 max-w-3xl mx-auto">
                <div className="mb-6 flex items-center justify-between">
                    <h1 className="text-3xl font-bold text-gray-900 dark:text-white">Create Unit</h1>
                    <Link href={route('units.index')} className="text-primary-600">Back</Link>
                </div>
                <form onSubmit={submit} className="bg-white dark:bg-gray-800 p-6 rounded-lg border border-gray-200 dark:border-gray-700 space-y-4">
                    <div>
                        <label className="block text-sm font-medium mb-1">Unit Name *</label>
                        <input value={data.name} onChange={(e) => setData('name', e.target.value)} className="w-full rounded-md border-gray-300 dark:bg-gray-900 dark:border-gray-700" required />
                        {errors.name && <p className="text-red-600 text-sm mt-1">{errors.name}</p>}
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Code</label>
                        <input value={data.code} onChange={(e) => setData('code', e.target.value)} className="w-full rounded-md border-gray-300 dark:bg-gray-900 dark:border-gray-700" />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={data.allows_decimal} onChange={(e) => setData('allows_decimal', e.target.checked)} />
                        Allow decimal quantities
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} />
                        Active
                    </label>
                    <div>
                        <label className="block text-sm font-medium mb-2">Mapped Categories</label>
                        <div className="space-y-2">
                            {categories.map((category) => (
                                <label key={category.id} className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={data.category_ids.includes(category.id)}
                                        onChange={() => toggleCategory(category.id)}
                                    />
                                    {category.name}
                                </label>
                            ))}
                        </div>
                        {errors.category_ids && <p className="text-red-600 text-sm mt-1">{errors.category_ids}</p>}
                    </div>
                    <button disabled={processing} className="bg-primary-600 text-white px-4 py-2 rounded-lg">
                        {processing ? 'Saving...' : 'Save Unit'}
                    </button>
                </form>
            </div>
        </SidebarLayout>
    );
}
