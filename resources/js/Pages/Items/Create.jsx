import { useEffect, useMemo, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { ArrowLeftIcon } from '@heroicons/react/24/outline';
import { route } from '@/utils/route';

function gstMasterLabel(master) {
    const zeroTax = ['exempted', 'exempt', 'nil_rated', 'non_gst'].includes(master.classification);
    const rate = Number(master.igst_percentage ?? master.gst_percentage ?? 0);
    const classification = master.classification.replaceAll('_', ' ');
    return `${master.tax_name} - ${zeroTax ? classification : `${rate}% GST`}`;
}

export default function Create({ categories = [], gstMasters = [], canManageStock = false, flash }) {
    const { data, setData, post, processing, errors } = useForm({
        category_id: '',
        name: '',
        hsn_code: '',
        description: '',
        allowed_unit_ids: [],
        primary_unit_id: '',
        secondary_unit_id: '',
        conversion_factor: '',
        gst_master_id: '',
        gst_classification: '',
        gst_percentage: '0',
        purchase_rate: '0',
        selling_rate: '0',
        default_discount_percentage: '0',
        opening_stock: '0',
        current_stock: '0',
        minimum_stock: '0',
    });
    const [nameCheckMessage, setNameCheckMessage] = useState('');

    const selectedCategory = useMemo(
        () => categories.find((c) => String(c.id) === String(data.category_id)),
        [categories, data.category_id]
    );
    const availableUnits = selectedCategory?.units || [];
    const selectedGstMaster = gstMasters.find((master) => String(master.id) === String(data.gst_master_id));

    useEffect(() => {
        if (flash?.success) window.showSuccess?.(flash.success);
        if (flash?.error) window.showError?.(flash.error);
    }, [flash]);

    useEffect(() => {
        if (errors.current_stock) window.showError?.(errors.current_stock);
    }, [errors.current_stock]);

    useEffect(() => {
        const itemName = data.name.trim();
        if (!itemName) {
            setNameCheckMessage('');
            return;
        }
        const abortController = new AbortController();
        const timer = window.setTimeout(async () => {
            try {
                const params = new URLSearchParams({ name: itemName });
                const response = await fetch(`/items-api/check-duplicate?${params}`, {
                    headers: { Accept: 'application/json' },
                    signal: abortController.signal,
                });
                if (!response.ok) return;
                const payload = await response.json();
                setNameCheckMessage(payload.exists ? payload.message : '');
            } catch (error) {
                if (error.name !== 'AbortError') console.error(error);
            }
        }, 400);
        return () => {
            abortController.abort();
            window.clearTimeout(timer);
        };
    }, [data.name]);

    const onCategoryChange = (categoryId) => {
        setData({
            ...data,
            category_id: categoryId,
            allowed_unit_ids: [],
            primary_unit_id: '',
            secondary_unit_id: '',
            conversion_factor: '',
        });
    };

    const toggleAllowedUnit = (unitId) => {
        const id = Number(unitId);
        const next = data.allowed_unit_ids.includes(id)
            ? data.allowed_unit_ids.filter((x) => x !== id)
            : [...data.allowed_unit_ids, id];
        const patch = { allowed_unit_ids: next };
        if (!next.includes(Number(data.primary_unit_id))) patch.primary_unit_id = '';
        if (!next.includes(Number(data.secondary_unit_id))) patch.secondary_unit_id = '';
        setData({ ...data, ...patch });
    };

    const onGstMasterChange = (gstMasterId) => {
        const master = gstMasters.find((g) => String(g.id) === String(gstMasterId));
        setData({
            ...data,
            gst_master_id: gstMasterId,
            gst_classification: master?.classification || '',
            gst_percentage: master ? String(master.gst_percentage ?? 0) : data.gst_percentage,
        });
    };

    const primaryUnit = availableUnits.find((u) => String(u.id) === String(data.primary_unit_id));
    const openingStep = primaryUnit && !primaryUnit.allows_decimal ? '1' : '0.001';

    const handleSubmit = (e) => {
        e.preventDefault();
        if (nameCheckMessage) return;
        post(route('items.store'));
    };

    return (
        <SidebarLayout>
            <Head title="Create Product" />
            <div className="p-6">
                <div className="mb-6 flex items-center gap-4">
                    <Link href={route('items.index')} className="text-primary-600">
                        <ArrowLeftIcon className="w-6 h-6" />
                    </Link>
                    <div>
                        <h1 className="text-3xl font-bold text-gray-900 dark:text-white">Create Product</h1>
                        <p className="text-gray-600 dark:text-gray-400 mt-1">Add a product to the product master.</p>
                    </div>
                </div>

                <div className="max-w-3xl bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-6">
                    <form onSubmit={handleSubmit} className="space-y-5">
                        <div>
                            <label className="block text-sm font-medium mb-2">Category *</label>
                            <select
                                value={data.category_id}
                                onChange={(e) => onCategoryChange(e.target.value)}
                                className="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600"
                                required
                            >
                                <option value="">Select category</option>
                                {categories.map((category) => (
                                    <option key={category.id} value={category.id}>{category.name}</option>
                                ))}
                            </select>
                            {errors.category_id && <p className="text-red-600 text-sm mt-1">{errors.category_id}</p>}
                        </div>

                        <div>
                            <label className="block text-sm font-medium mb-2">Product Name *</label>
                            <input
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                className="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600"
                                required
                            />
                            {(errors.name || nameCheckMessage) && (
                                <p className="text-red-600 text-sm mt-1">{errors.name || nameCheckMessage}</p>
                            )}
                        </div>

                        <div>
                            <label className="block text-sm font-medium mb-2">HSN Code</label>
                            <input
                                value={data.hsn_code}
                                onChange={(e) => setData('hsn_code', e.target.value)}
                                className="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600"
                                placeholder="Enter client-provided HSN only"
                            />
                        </div>

                        <div>
                            <label className="block text-sm font-medium mb-2">Description</label>
                            <textarea
                                value={data.description}
                                onChange={(e) => setData('description', e.target.value)}
                                rows="3"
                                className="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600"
                            />
                        </div>

                        <div>
                            <label className="block text-sm font-medium mb-2">Allowed Units *</label>
                            {!data.category_id && <p className="text-sm text-gray-500">Select a category first.</p>}
                            <div className="space-y-2">
                                {availableUnits.map((unit) => (
                                    <label key={unit.id} className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={data.allowed_unit_ids.includes(unit.id)}
                                            onChange={() => toggleAllowedUnit(unit.id)}
                                        />
                                        {unit.name}{unit.allows_decimal ? '' : ' (whole only)'}
                                    </label>
                                ))}
                            </div>
                            {errors.allowed_unit_ids && <p className="text-red-600 text-sm mt-1">{errors.allowed_unit_ids}</p>}
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label className="block text-sm font-medium mb-2">Primary Unit *</label>
                                <select
                                    value={data.primary_unit_id}
                                    onChange={(e) => setData('primary_unit_id', e.target.value)}
                                    className="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600"
                                    required
                                >
                                    <option value="">Select</option>
                                    {availableUnits
                                        .filter((u) => data.allowed_unit_ids.includes(u.id))
                                        .map((unit) => (
                                            <option key={unit.id} value={unit.id}>{unit.name}</option>
                                        ))}
                                </select>
                                {errors.primary_unit_id && <p className="text-red-600 text-sm mt-1">{errors.primary_unit_id}</p>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium mb-2">Secondary Unit</label>
                                <select
                                    value={data.secondary_unit_id}
                                    onChange={(e) => setData('secondary_unit_id', e.target.value)}
                                    className="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600"
                                >
                                    <option value="">None</option>
                                    {availableUnits
                                        .filter((u) => data.allowed_unit_ids.includes(u.id) && String(u.id) !== String(data.primary_unit_id))
                                        .map((unit) => (
                                            <option key={unit.id} value={unit.id}>{unit.name}</option>
                                        ))}
                                </select>
                            </div>
                        </div>

                        {data.secondary_unit_id && (
                            <div>
                                <label className="block text-sm font-medium mb-2">Conversion Factor (optional)</label>
                                <input
                                    type="number"
                                    step="0.0001"
                                    min="0.0001"
                                    value={data.conversion_factor}
                                    onChange={(e) => setData('conversion_factor', e.target.value)}
                                    className="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600"
                                    placeholder="Secondary units per 1 primary — leave blank for separate stock"
                                />
                                <p className="text-xs text-gray-500 mt-1">Do not invent conversion values. Leave blank to keep unit-wise stock.</p>
                            </div>
                        )}

                        <div>
                            <label className="block text-sm font-medium mb-2">GST Master *</label>
                            <select
                                value={data.gst_master_id}
                                onChange={(e) => onGstMasterChange(e.target.value)}
                                className="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600"
                                required
                            >
                                <option value="">Select GST Master</option>
                                {gstMasters.map((g) => (
                                    <option key={g.id} value={g.id}>
                                        {gstMasterLabel(g)}
                                    </option>
                                ))}
                            </select>
                            {errors.gst_master_id && <p className="text-red-600 text-sm mt-1">{errors.gst_master_id}</p>}
                            {selectedGstMaster && <p className="text-sm text-gray-600 dark:text-gray-400 mt-1">{gstMasterLabel(selectedGstMaster)}</p>}
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label className="block text-sm font-medium mb-2">Purchase Rate</label>
                                <input type="number" step="0.01" min="0" value={data.purchase_rate} onChange={(e) => setData('purchase_rate', e.target.value)} className="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600" />
                            </div>
                            <div>
                                <label className="block text-sm font-medium mb-2">Selling Rate</label>
                                <input type="number" step="0.01" min="0" value={data.selling_rate} onChange={(e) => setData('selling_rate', e.target.value)} className="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600" />
                            </div>
                            <div>
                                <label className="block text-sm font-medium mb-2">Current Stock ({primaryUnit?.name || 'primary unit'})</label>
                                <input type="number" step={openingStep} min="0" value={data.current_stock} disabled={!canManageStock} onChange={(e) => setData('current_stock', e.target.value)} className="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600 disabled:opacity-60" />
                                {errors.current_stock && <p className="text-red-600 text-sm mt-1">{errors.current_stock}</p>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium mb-2">Minimum Stock</label>
                                <input type="number" step="0.01" min="0" value={data.minimum_stock} onChange={(e) => setData('minimum_stock', e.target.value)} className="w-full px-3 py-2 border rounded-lg dark:bg-gray-700 dark:border-gray-600" />
                            </div>
                        </div>

                        <div className="flex gap-3 pt-4 border-t border-gray-200 dark:border-gray-700">
                            <button type="submit" disabled={processing || !!nameCheckMessage} className="bg-primary-600 text-white px-4 py-2 rounded-lg disabled:opacity-50">
                                {processing ? 'Saving...' : 'Create Product'}
                            </button>
                            <Link href={route('items.index')} className="px-4 py-2 rounded-lg border">Cancel</Link>
                        </div>
                    </form>
                </div>
            </div>
        </SidebarLayout>
    );
}
