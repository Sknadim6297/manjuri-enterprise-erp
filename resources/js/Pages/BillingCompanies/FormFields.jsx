import { useEffect, useState } from 'react';

const inputClass =
    'w-full border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary-500';

export default function FormFields({ data, setData, errors = {}, existingLogoUrl = null }) {
    const [logoPreview, setLogoPreview] = useState(null);
    const addresses = Array.isArray(data.addresses) ? data.addresses : [''];

    useEffect(() => () => {
        if (logoPreview) URL.revokeObjectURL(logoPreview);
    }, [logoPreview]);

    const updateAddress = (index, value) => {
        const next = [...addresses];
        next[index] = value;
        setData('addresses', next);
        if (index === 0) setData('address', value);
        if (index === 1) setData('address_2', value);
    };

    const addAddress = () => setData('addresses', [...addresses, '']);
    const removeAddress = (index) => {
        const next = addresses.filter((_, i) => i !== index);
        setData('addresses', next.length ? next : ['']);
        setData('address', next[0] || '');
        setData('address_2', next[1] || '');
    };

    return (
        <div className="space-y-8">
            <section className="space-y-4">
                <h2 className="text-lg font-semibold text-gray-900 dark:text-white">Company Identity</h2>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="md:col-span-2">
                        <label className="block text-sm font-medium mb-1">Company Name *</label>
                        <input className={inputClass} value={data.name || ''} onChange={(e) => setData('name', e.target.value)} required />
                        {errors.name && <p className="text-red-600 text-sm mt-1">{errors.name}</p>}
                    </div>
                    <div className="flex items-center gap-2">
                        <input
                            id="is_gst_registered"
                            type="checkbox"
                            checked={!!data.is_gst_registered}
                            onChange={(e) => setData('is_gst_registered', e.target.checked)}
                        />
                        <label htmlFor="is_gst_registered" className="text-sm">GST Registered</label>
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">GSTIN {data.is_gst_registered ? '*' : ''}</label>
                        <input
                            className={inputClass}
                            value={data.gstin || ''}
                            onChange={(e) => setData('gstin', e.target.value.toUpperCase())}
                            maxLength={15}
                            disabled={!data.is_gst_registered}
                        />
                        {errors.gstin && <p className="text-red-600 text-sm mt-1">{errors.gstin}</p>}
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">PAN</label>
                        <input className={inputClass} value={data.pan || ''} onChange={(e) => setData('pan', e.target.value.toUpperCase())} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Email</label>
                        <input type="email" className={inputClass} value={data.email || ''} onChange={(e) => setData('email', e.target.value)} />
                    </div>
                </div>
            </section>

            <section className="space-y-4">
                <h2 className="text-lg font-semibold text-gray-900 dark:text-white">Address</h2>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label className="block text-sm font-medium mb-1">Village</label>
                        <input className={inputClass} value={data.village || ''} onChange={(e) => setData('village', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Post Office</label>
                        <input className={inputClass} value={data.post_office || ''} onChange={(e) => setData('post_office', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">District</label>
                        <input className={inputClass} value={data.district || ''} onChange={(e) => setData('district', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">PIN</label>
                        <input className={inputClass} value={data.pin || ''} onChange={(e) => setData('pin', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">State</label>
                        <input className={inputClass} value={data.state || ''} onChange={(e) => setData('state', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">State Code</label>
                        <input className={inputClass} value={data.state_code || ''} onChange={(e) => setData('state_code', e.target.value)} maxLength={2} />
                    </div>
                </div>
                <div className="space-y-3">
                    <div className="flex items-center justify-between">
                        <label className="block text-sm font-medium">Billing Addresses</label>
                        <button type="button" onClick={addAddress} className="text-sm text-primary-600 hover:text-primary-700">Add address</button>
                    </div>
                    {addresses.map((address, index) => (
                        <div key={index} className="flex gap-2">
                            <textarea
                                className={inputClass}
                                rows={2}
                                value={address || ''}
                                onChange={(e) => updateAddress(index, e.target.value)}
                                placeholder={`Address ${index + 1}`}
                            />
                            {addresses.length > 1 && (
                                <button type="button" onClick={() => removeAddress(index)} className="text-red-600 text-sm px-2">Remove</button>
                            )}
                        </div>
                    ))}
                </div>
            </section>

            <section className="space-y-4">
                <h2 className="text-lg font-semibold text-gray-900 dark:text-white">Contact</h2>
                <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label className="block text-sm font-medium mb-1">Phone 1</label>
                        <input className={inputClass} value={data.phone_1 || ''} onChange={(e) => setData('phone_1', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Phone 2</label>
                        <input className={inputClass} value={data.phone_2 || ''} onChange={(e) => setData('phone_2', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Phone 3</label>
                        <input className={inputClass} value={data.phone_3 || ''} onChange={(e) => setData('phone_3', e.target.value)} />
                    </div>
                </div>
            </section>

            <section className="space-y-4">
                <h2 className="text-lg font-semibold text-gray-900 dark:text-white">Invoice &amp; Legal</h2>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label className="block text-sm font-medium mb-1">Invoice Number Format</label>
                        <input className={inputClass} value={data.invoice_number_format || '{n}/{fy}'} onChange={(e) => setData('invoice_number_format', e.target.value)} />
                        <p className="text-xs text-gray-500 mt-1">Use {'{n}'} for sequence and {'{fy}'} for financial year.</p>
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Sequence Start</label>
                        <input type="number" min={1} className={inputClass} value={data.invoice_sequence_start ?? 1} onChange={(e) => setData('invoice_sequence_start', parseInt(e.target.value, 10) || 1)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Jurisdiction</label>
                        <input className={inputClass} value={data.jurisdiction || ''} onChange={(e) => setData('jurisdiction', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Authorised Signatory Label</label>
                        <input className={inputClass} value={data.authorised_signatory_label || 'Authorised Signatory'} onChange={(e) => setData('authorised_signatory_label', e.target.value)} />
                    </div>
                    <div className="md:col-span-2">
                        <label className="block text-sm font-medium mb-1">Declaration</label>
                        <textarea className={inputClass} rows={3} value={data.declaration || ''} onChange={(e) => setData('declaration', e.target.value)} />
                    </div>
                    <div className="md:col-span-2">
                        <label className="block text-sm font-medium mb-1">Payment Terms</label>
                        <textarea className={inputClass} rows={3} value={data.payment_terms || ''} onChange={(e) => setData('payment_terms', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Payment Mode</label>
                        <input className={inputClass} value={data.payment_mode || ''} onChange={(e) => setData('payment_mode', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Godown</label>
                        <input className={inputClass} value={data.godown || ''} onChange={(e) => setData('godown', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Transport</label>
                        <input className={inputClass} value={data.transport || ''} onChange={(e) => setData('transport', e.target.value)} />
                    </div>
                </div>
            </section>

            <section className="space-y-4">
                <h2 className="text-lg font-semibold text-gray-900 dark:text-white">Bank Details</h2>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label className="block text-sm font-medium mb-1">Bank</label>
                        <input className={inputClass} value={data.bank || ''} onChange={(e) => setData('bank', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Account No.</label>
                        <input className={inputClass} value={data.account_no || ''} onChange={(e) => setData('account_no', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">IFSC</label>
                        <input className={inputClass} value={data.ifsc || ''} onChange={(e) => setData('ifsc', e.target.value.toUpperCase())} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Branch</label>
                        <input className={inputClass} value={data.branch || ''} onChange={(e) => setData('branch', e.target.value)} />
                    </div>
                    <div>
                        <label className="block text-sm font-medium mb-1">Account Type</label>
                        <input className={inputClass} value={data.account_type || ''} onChange={(e) => setData('account_type', e.target.value)} />
                    </div>
                </div>
            </section>

            <section className="space-y-4">
                <h2 className="text-lg font-semibold text-gray-900 dark:text-white">Branding &amp; Status</h2>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label className="block text-sm font-medium mb-1">Logo</label>
                        <input
                            type="file"
                            accept="image/*"
                            onChange={(e) => {
                                const file = e.target.files?.[0] || null;
                                setData('logo', file);
                                if (logoPreview) URL.revokeObjectURL(logoPreview);
                                setLogoPreview(file ? URL.createObjectURL(file) : null);
                                if (file) setData('use_text_branding', false);
                            }}
                        />
                        {(logoPreview || existingLogoUrl) && (
                            <img src={logoPreview || existingLogoUrl} alt="Logo preview" className="mt-2 h-16 object-contain" />
                        )}
                    </div>
                    <div className="space-y-3 pt-6">
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={!!data.use_text_branding} onChange={(e) => setData('use_text_branding', e.target.checked)} />
                            Use text branding
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={!!data.is_active} onChange={(e) => setData('is_active', e.target.checked)} />
                            Active
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={!!data.is_default} onChange={(e) => setData('is_default', e.target.checked)} />
                            Default billing company
                        </label>
                    </div>
                </div>
            </section>
        </div>
    );
}
