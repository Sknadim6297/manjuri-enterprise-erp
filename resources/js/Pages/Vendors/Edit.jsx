import React, { useEffect } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { route } from '@/utils/route';
import { normalizeGstin, validatePartyGstin } from '@/utils/gstin';

export default function Edit({ vendor, flash }) {
    const { data, setData, put, processing, errors, transform } = useForm({
        name: vendor.name || '',
        email: vendor.email || '',
        mobile_number: vendor.mobile_number || '',
        address: vendor.address || '',
        shipping_address: vendor.shipping_address || '',
        pincode: vendor.pincode || '',
        location: vendor.location || '',
        state: vendor.state || '',
        state_code: vendor.state_code || '',
        alternate_mobile: vendor.alternate_mobile || '',
        supply_of_goods: vendor.supply_of_goods || '',
        gst_number: vendor.gst_number || '',
        is_gst_registered: !!vendor.is_gst_registered,
        opening_balance: String(vendor.opening_balance ?? 0),
        is_active: vendor.is_active ?? true
    });

    transform((form) => ({
        ...form,
        gst_number: normalizeGstin(form.gst_number),
        is_gst_registered: !!form.is_gst_registered,
    }));

    // Show flash messages as toasts
    useEffect(() => {
        if (flash?.success) {
            window.showSuccess(flash.success);
        }
        if (flash?.error) {
            window.showError(flash.error);
        }
        if (flash?.warning) {
            window.showWarning(flash.warning);
        }
        if (flash?.info) {
            window.showInfo(flash.info);
        }
    }, [flash]);

    const handleSubmit = (e) => {
        e.preventDefault();
        const gstError = validatePartyGstin(data.gst_number, data.is_gst_registered);
        if (gstError) {
            window.showError?.(gstError);
            return;
        }
        put(route('vendors.update', vendor.id));
    };

    const formatDate = (dateStr) => {
        if (!dateStr) return '-';
        const date = new Date(dateStr);
        return date.toLocaleDateString('en-IN');
    };

    const formatTime = (timeStr) => {
        if (!timeStr) return '-';
        return timeStr.slice(0, 5); // HH:MM format
    };

    return (
        <SidebarLayout>
            <Head title={`Edit ${vendor.name}`} />
            
            <div className="p-6">
                <div className="max-w-4xl mx-auto">
                    <div className="flex items-center justify-between mb-6">
                        <div>
                            <h1 className="text-3xl font-bold text-gray-900 dark:text-white">Edit Vendor</h1>
                            <p className="text-gray-600 dark:text-gray-400 mt-2">Update vendor information</p>
                        </div>
                        <div className="flex space-x-3">
                            <Link
                                href={route('vendors.index')}
                                className="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg transition-colors duration-200"
                            >
                                Back to Vendors
                            </Link>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700">
                        {/* Vendor Details Header */}
                        <div className="px-6 py-4 border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-700">
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div>
                                    <p className="text-sm font-medium text-gray-500 dark:text-gray-400">Vendor ID</p>
                                    <p className="text-lg font-semibold text-primary-600 dark:text-primary-400">{vendor.vend_id}</p>
                                </div>
                                <div>
                                    <p className="text-sm font-medium text-gray-500 dark:text-gray-400">Created Date</p>
                                    <p className="text-sm text-gray-900 dark:text-white">{formatDate(vendor.date)}</p>
                                </div>
                                <div>
                                    <p className="text-sm font-medium text-gray-500 dark:text-gray-400">Created Time</p>
                                    <p className="text-sm text-gray-900 dark:text-white">{formatTime(vendor.time)}</p>
                                </div>
                            </div>
                        </div>

                        <form onSubmit={handleSubmit} className="p-6" noValidate>
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                            {/* Vendor Name */}
                            <div>
                                <label htmlFor="name" className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                    Vendor Name <span className="text-red-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    className={`w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500 ${errors.name ? 'border-red-500' : ''}`}
                                    placeholder="Enter vendor name"
                                />
                                {errors.name && <p className="mt-1 text-sm text-red-600">{errors.name}</p>}
                            </div>

                            {/* Mobile Number */}
                            <div>
                                <label htmlFor="mobile_number" className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                    Mobile Number <span className="text-red-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="mobile_number"
                                    value={data.mobile_number}
                                    onChange={(e) => setData('mobile_number', e.target.value)}
                                    className={`w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500 ${errors.mobile_number ? 'border-red-500' : ''}`}
                                    placeholder="Enter mobile number"
                                    maxLength="10"
                                />
                                {errors.mobile_number && <p className="mt-1 text-sm text-red-600">{errors.mobile_number}</p>}
                            </div>

                            {/* Address */}
                            <div className="md:col-span-2">
                                <label htmlFor="address" className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                    Address <span className="text-red-500">*</span>
                                </label>
                                <textarea
                                    id="address"
                                    rows="3"
                                    value={data.address}
                                    onChange={(e) => setData('address', e.target.value)}
                                    className={`w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500 ${errors.address ? 'border-red-500' : ''}`}
                                    placeholder="Enter complete address"
                                />
                                {errors.address && <p className="mt-1 text-sm text-red-600">{errors.address}</p>}
                            </div>

                            {/* Pincode */}
                            <div>
                                <label htmlFor="pincode" className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                    Pincode <span className="text-red-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="pincode"
                                    value={data.pincode}
                                    onChange={(e) => setData('pincode', e.target.value)}
                                    className={`w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500 ${errors.pincode ? 'border-red-500' : ''}`}
                                    placeholder="Enter 6-digit pincode"
                                    maxLength="6"
                                />
                                {errors.pincode && <p className="mt-1 text-sm text-red-600">{errors.pincode}</p>}
                            </div>

                            {/* Location */}
                            <div>
                                <label htmlFor="location" className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                    Location <span className="text-red-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="location"
                                    value={data.location}
                                    onChange={(e) => setData('location', e.target.value)}
                                    className={`w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500 ${errors.location ? 'border-red-500' : ''}`}
                                    placeholder="Enter location/city"
                                />
                                {errors.location && <p className="mt-1 text-sm text-red-600">{errors.location}</p>}
                            </div>

                            {/* Alternate Mobile */}
                            <div>
                                <label htmlFor="alternate_mobile" className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                    Alternate Mobile
                                </label>
                                <input
                                    type="text"
                                    id="alternate_mobile"
                                    value={data.alternate_mobile}
                                    onChange={(e) => setData('alternate_mobile', e.target.value)}
                                    className={`w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500 ${errors.alternate_mobile ? 'border-red-500' : ''}`}
                                    placeholder="Enter alternate mobile number"
                                    maxLength="10"
                                />
                                {errors.alternate_mobile && <p className="mt-1 text-sm text-red-600">{errors.alternate_mobile}</p>}
                            </div>

                            {/* Supply of Goods */}
                            <div>
                                <label htmlFor="supply_of_goods" className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                    Supply of Items <span className="text-red-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="supply_of_goods"
                                    value={data.supply_of_goods}
                                    onChange={(e) => setData('supply_of_goods', e.target.value)}
                                    className={`w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500 ${errors.supply_of_goods ? 'border-red-500' : ''}`}
                                    placeholder="e.g., Electronics, Furniture, Raw Materials"
                                />
                                {errors.supply_of_goods && <p className="mt-1 text-sm text-red-600">{errors.supply_of_goods}</p>}
                            </div>

                            <div className="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Email</label>
                                    <input type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white" />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Shipping Address</label>
                                    <input value={data.shipping_address} onChange={(e) => setData('shipping_address', e.target.value)} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white" />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">State</label>
                                    <input value={data.state} onChange={(e) => setData('state', e.target.value)} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white" />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">State Code</label>
                                    <input value={data.state_code} onChange={(e) => setData('state_code', e.target.value)} maxLength={4} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white" />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Opening Balance</label>
                                    <input type="number" step="0.01" value={data.opening_balance} onChange={(e) => setData('opening_balance', e.target.value)} className="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white" />
                                </div>
                                <label className="flex items-center gap-2 text-sm mt-6">
                                    <input type="checkbox" checked={data.is_gst_registered} onChange={(e) => setData('is_gst_registered', e.target.checked)} />
                                    GST Registered
                                </label>
                            </div>

                            {/* GST Number */}
                            <div className="md:col-span-2">
                                <label htmlFor="gst_number" className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                    GSTIN
                                    {data.is_gst_registered ? (
                                        <span className="text-red-500 ml-1">*</span>
                                    ) : (
                                        <span className="text-gray-400 text-xs font-normal ml-1">(optional)</span>
                                    )}
                                </label>
                                <input
                                    type="text"
                                    id="gst_number"
                                    value={data.gst_number}
                                    onChange={(e) => setData('gst_number', e.target.value.toUpperCase())}
                                    className={`w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500 font-mono ${errors.gst_number ? 'border-red-500' : ''}`}
                                    placeholder={data.is_gst_registered ? 'Enter 15-character GSTIN (e.g., 22AAAAA0000A1Z5)' : 'Optional — leave blank if not GST registered'}
                                    maxLength="15"
                                    aria-required={data.is_gst_registered}
                                />
                                {errors.gst_number && <p className="mt-1 text-sm text-red-600">{errors.gst_number}</p>}
                                <p className="mt-1 text-xs text-gray-500">
                                    {data.is_gst_registered
                                        ? 'Required: valid 15-character GSTIN when GST Registered is checked.'
                                        : 'Not required for unregistered vendors. If entered, must be a valid 15-character GSTIN.'}
                                </p>
                            </div>

                            {/* Status */}
                            <div className="md:col-span-2">
                                <label className="flex items-center">
                                    <input
                                        type="checkbox"
                                        checked={data.is_active}
                                        onChange={(e) => setData('is_active', e.target.checked)}
                                        className="rounded border-gray-300 dark:border-gray-600 text-primary-600 shadow-sm focus:border-primary-500 focus:ring-primary-500"
                                    />
                                    <span className="ml-2 text-sm text-gray-700 dark:text-gray-300">Active Vendor</span>
                                </label>
                                <p className="mt-1 text-xs text-gray-500">Uncheck to mark this vendor as inactive</p>
                            </div>
                        </div>

                        <div className="flex justify-end mt-6 space-x-3">
                            <Link
                                href={route('vendors.index')}
                                className="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg transition-colors duration-200"
                            >
                                Cancel
                            </Link>
                            <button
                                type="submit"
                                disabled={processing}
                                className="bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 rounded-lg transition-colors duration-200 disabled:opacity-50"
                            >
                                {processing ? 'Updating...' : 'Update Vendor'}
                            </button>
                        </div>
                    </form>
                </div>
                </div>
            </div>
        </SidebarLayout>
    );
}
