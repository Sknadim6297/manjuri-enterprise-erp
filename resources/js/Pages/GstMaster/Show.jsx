import { Head, Link } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { route } from '@/utils/route';

export default function Show({ gstMaster }) {
    return (
        <SidebarLayout>
            <Head title={`GST: ${gstMaster.tax_name}`} />
            <div className="p-6 max-w-3xl mx-auto">
                <div className="mb-6 flex justify-between items-center">
                    <h1 className="text-3xl font-bold text-gray-900 dark:text-white">{gstMaster.tax_name}</h1>
                    <div className="space-x-3">
                        <Link href={route('gst-masters.edit', gstMaster.id)} className="text-primary-600">Edit</Link>
                        <Link href={route('gst-masters.index')} className="text-primary-600">Back</Link>
                    </div>
                </div>
                <div className="bg-white dark:bg-gray-800 p-6 rounded-lg border space-y-2 text-sm">
                    <p><span className="font-medium">Classification:</span> {gstMaster.classification}</p>
                    <p><span className="font-medium">GST %:</span> {gstMaster.gst_percentage}</p>
                    <p><span className="font-medium">CGST %:</span> {gstMaster.cgst_percentage}</p>
                    <p><span className="font-medium">SGST %:</span> {gstMaster.sgst_percentage}</p>
                    <p><span className="font-medium">IGST %:</span> {gstMaster.igst_percentage}</p>
                    {!gstMaster.configuration_valid && (
                        <p className="text-amber-700 dark:text-amber-300">This legacy taxable configuration needs correction before it can be assigned to a product.</p>
                    )}
                    <p><span className="font-medium">Status:</span> {gstMaster.is_active ? 'Active' : 'Inactive'}</p>
                </div>
            </div>
        </SidebarLayout>
    );
}
