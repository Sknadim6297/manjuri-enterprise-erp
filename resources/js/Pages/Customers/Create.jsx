import React, { useEffect } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { route } from '@/utils/route';
import { normalizeGstin, validatePartyGstin } from '@/utils/gstin';

export default function Create({ flash }) {
    const { data, setData, post, processing, errors, reset, transform } = useForm({
        name: '',
        email: '',
        mobile_number: '',
        address: '',
        delivery_address: '',
        pincode: '',
        location: '',
        state: '',
        state_code: '',
        alternate_mobile: '',
        source: '',
        gst_number: '',
        is_gst_registered: false,
        opening_balance: '0',
        is_active: true,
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

    const sourceOptions = [
        'Website',
        'Referral',
        'Social Media',
        'Advertisement',
        'Walk-in',
        'Phone Call',
        'Email',
        'Other'
    ];

    const submit = (e) => {
        e.preventDefault();
        const gstError = validatePartyGstin(data.gst_number, data.is_gst_registered);
        if (gstError) {
            window.showError?.(gstError);
            return;
        }

        post(route('customers.store'), {
            onSuccess: () => {
                reset();
            }
        });
    };

    return (
        <SidebarLayout>
            <Head title="Create Customer" />
            
            <div className="p-6">
                <div className="max-w-4xl mx-auto">
                    <div className="flex items-center justify-between mb-6">
                        <div>
                            <h1 className="text-3xl font-bold text-gray-900 dark:text-white">Create New Customer</h1>
                            <p className="text-gray-600 dark:text-gray-400 mt-2">Add a new customer to your database</p>
                        </div>
                        <div className="flex space-x-3">
                            <Link
                                href={route('customers.index')}
                                className="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg transition-colors duration-200"
                            >
                                Back to Customers
                            </Link>
                        </div>
                    </div>

                <div className="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700">
                    <form onSubmit={submit} className="p-6" noValidate>
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                            {/* Customer Name */}
                            <div className="md:col-span-2">
                                <label htmlFor="name" className="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Customer Name <span className="text-red-500">*</span>
                                </label>
                                <input
                                    id="name"
                                    type="text"
                                    value={data.name}
                                    className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-primary-500 dark:focus:border-primary-600 focus:ring-primary-500 dark:focus:ring-primary-600 rounded-md shadow-sm"
                                    onChange={(e) => setData('name', e.target.value)}
                                    required
                                />
                                {errors.name && <div className="text-red-600 text-sm mt-1">{errors.name}</div>}
                            </div>

                            {/* Mobile Number */}
                            <div>
                                <label htmlFor="email" className="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Email Address
                                </label>
                                <input
                                    id="email"
                                    type="email"
                                    value={data.email}
                                    className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-primary-500 dark:focus:border-primary-600 focus:ring-primary-500 dark:focus:ring-primary-600 rounded-md shadow-sm"
                                    onChange={(e) => setData('email', e.target.value)}
                                    placeholder="Enter email (optional)"
                                />
                                {errors.email && <div className="text-red-600 text-sm mt-1">{errors.email}</div>}
                            </div>

                            {/* Mobile Number */}
                            <div>
                                <label htmlFor="mobile_number" className="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Mobile Number <span className="text-red-500">*</span>
                                </label>
                                <input
                                    id="mobile_number"
                                    type="tel"
                                    value={data.mobile_number}
                                    className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-primary-500 dark:focus:border-primary-600 focus:ring-primary-500 dark:focus:ring-primary-600 rounded-md shadow-sm"
                                    onChange={(e) => setData('mobile_number', e.target.value)}
                                    placeholder="Enter mobile number"
                                    required
                                />
                                {errors.mobile_number && <div className="text-red-600 text-sm mt-1">{errors.mobile_number}</div>}
                            </div>

                            {/* Alternate Mobile */}
                            <div>
                                <label htmlFor="alternate_mobile" className="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Alternate Mobile
                                </label>
                                <input
                                    id="alternate_mobile"
                                    type="tel"
                                    value={data.alternate_mobile}
                                    className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-primary-500 dark:focus:border-primary-600 focus:ring-primary-500 dark:focus:ring-primary-600 rounded-md shadow-sm"
                                    onChange={(e) => {
                                        const value = e.target.value.replace(/\D/g, '').slice(0, 10);
                                        setData('alternate_mobile', value);
                                    }}
                                    placeholder="Enter 10-digit alternate number (optional)"
                                    maxLength="10"
                                    pattern="[0-9]{10}"
                                />
                                <p className="text-sm text-gray-500 mt-1">Optional: Enter exactly 10 digits</p>
                                {errors.alternate_mobile && <div className="text-red-600 text-sm mt-1">{errors.alternate_mobile}</div>}
                            </div>

                            {/* Address */}
                            <div className="md:col-span-2">
                                <label htmlFor="address" className="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Address
                                </label>
                                <textarea
                                    id="address"
                                    value={data.address}
                                    rows={3}
                                    className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-primary-500 dark:focus:border-primary-600 focus:ring-primary-500 dark:focus:ring-primary-600 rounded-md shadow-sm"
                                    onChange={(e) => setData('address', e.target.value)}
                                    placeholder="Customer's full address"
                                />
                                {errors.address && <div className="text-red-600 text-sm mt-1">{errors.address}</div>}
                            </div>

                            {/* Delivery Address */}
                            <div className="md:col-span-2">
                                <label htmlFor="delivery_address" className="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Delivery Address
                                </label>
                                <textarea
                                    id="delivery_address"
                                    value={data.delivery_address}
                                    rows={3}
                                    className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-primary-500 dark:focus:border-primary-600 focus:ring-primary-500 dark:focus:ring-primary-600 rounded-md shadow-sm"
                                    onChange={(e) => setData('delivery_address', e.target.value)}
                                    placeholder="Optional delivery address for invoice billing"
                                />
                                {errors.delivery_address && <div className="text-red-600 text-sm mt-1">{errors.delivery_address}</div>}
                            </div>

                            {/* Pincode */}
                            <div>
                                <label htmlFor="pincode" className="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Pincode <span className="text-red-500">*</span>
                                </label>
                                <input
                                    id="pincode"
                                    type="text"
                                    value={data.pincode}
                                    className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-primary-500 dark:focus:border-primary-600 focus:ring-primary-500 dark:focus:ring-primary-600 rounded-md shadow-sm"
                                    onChange={(e) => {
                                        const value = e.target.value.replace(/\D/g, '').slice(0, 6);
                                        setData('pincode', value);
                                    }}
                                    placeholder="Enter 6-digit pincode"
                                    maxLength="6"
                                    pattern="[0-9]{6}"
                                    required
                                />
                                <p className="text-sm text-gray-500 mt-1">Enter exactly 6 digits</p>
                                {errors.pincode && <div className="text-red-600 text-sm mt-1">{errors.pincode}</div>}
                            </div>

                            {/* Location */}
                            <div>
                                <label htmlFor="location" className="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Location
                                </label>
                                <input
                                    id="location"
                                    type="text"
                                    value={data.location}
                                    className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-primary-500 dark:focus:border-primary-600 focus:ring-primary-500 dark:focus:ring-primary-600 rounded-md shadow-sm"
                                    onChange={(e) => setData('location', e.target.value)}
                                    placeholder="City, State"
                                />
                                {errors.location && <div className="text-red-600 text-sm mt-1">{errors.location}</div>}
                            </div>

                            {/* Source */}
                            <div>
                                <label htmlFor="source" className="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Source <span className="text-red-500">*</span>
                                </label>
                                <select
                                    id="source"
                                    value={data.source}
                                    className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-primary-500 dark:focus:border-primary-600 focus:ring-primary-500 dark:focus:ring-primary-600 rounded-md shadow-sm"
                                    onChange={(e) => setData('source', e.target.value)}
                                    required
                                >
                                    <option value="">Select Source</option>
                                    {sourceOptions.map((source) => (
                                        <option key={source} value={source}>
                                            {source}
                                        </option>
                                    ))}
                                </select>
                                {errors.source && <div className="text-red-600 text-sm mt-1">{errors.source}</div>}
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300">State</label>
                                    <input value={data.state} onChange={(e) => setData('state', e.target.value)} className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm" />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300">State Code</label>
                                    <input value={data.state_code} onChange={(e) => setData('state_code', e.target.value)} maxLength={4} className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm" />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300">Opening Balance</label>
                                    <input type="number" step="0.01" value={data.opening_balance} onChange={(e) => setData('opening_balance', e.target.value)} className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm" />
                                </div>
                                <label className="flex items-center gap-2 text-sm mt-6">
                                    <input type="checkbox" checked={data.is_gst_registered} onChange={(e) => setData('is_gst_registered', e.target.checked)} />
                                    GST Registered
                                </label>
                            </div>

                            {/* GSTIN */}
                            <div>
                                <label htmlFor="gst_number" className="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    GSTIN
                                    {data.is_gst_registered ? (
                                        <span className="text-red-500 ml-1">*</span>
                                    ) : (
                                        <span className="text-gray-400 text-xs font-normal ml-1">(optional)</span>
                                    )}
                                </label>
                                <input
                                    id="gst_number"
                                    type="text"
                                    value={data.gst_number}
                                    className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-primary-500 dark:focus:border-primary-600 focus:ring-primary-500 dark:focus:ring-primary-600 rounded-md shadow-sm font-mono"
                                    onChange={(e) => setData('gst_number', e.target.value.toUpperCase())}
                                    placeholder={data.is_gst_registered ? 'Enter 15-character GSTIN (e.g., 22AAAAA0000A1Z5)' : 'Optional — leave blank if not GST registered'}
                                    maxLength="15"
                                    aria-required={data.is_gst_registered}
                                />
                                {errors.gst_number && <div className="text-red-600 text-sm mt-1">{errors.gst_number}</div>}
                                <p className="mt-1 text-xs text-gray-500">
                                    {data.is_gst_registered
                                        ? 'Required: valid 15-character GSTIN when GST Registered is checked.'
                                        : 'Not required for unregistered customers. If entered, must be a valid 15-character GSTIN.'}
                                </p>
                            </div>
                        </div>

                        <div className="flex justify-end mt-6 space-x-3">
                            <Link
                                href={route('customers.index')}
                                className="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg transition-colors duration-200"
                            >
                                Cancel
                            </Link>
                            <button
                                type="submit"
                                disabled={processing}
                                className="bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 rounded-lg transition-colors duration-200 disabled:opacity-50"
                            >
                                {processing ? 'Creating...' : 'Create Customer'}
                            </button>
                        </div>
                    </form>
                </div>
                </div>
            </div>
        </SidebarLayout>
    );
}
