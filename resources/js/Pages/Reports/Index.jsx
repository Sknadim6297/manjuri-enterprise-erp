import { Head, Link } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { route } from '@/utils/route';

const links = [
    { title: 'Sales Summary', description: 'Product-wise sales with GST breakdown', href: 'reports.sales' },
    { title: 'Purchase Summary', description: 'Supplier purchases and eligible ITC', href: 'reports.purchase' },
    { title: 'Monthly Sales', description: 'April–March GST / Non-GST totals', href: 'reports.monthly-sales' },
    { title: 'Monthly Purchase', description: 'April–March purchase totals', href: 'reports.monthly-purchase' },
    { title: 'GST Summary', description: 'Output, input, ITC and HSN view', href: 'reports.gst' },
    { title: 'Party Ledger', description: 'Customer / vendor balances', href: 'reports.ledger' },
    { title: 'Stock Report', description: 'Unit-wise inventory', href: 'reports.stock' },
];

export default function Index() {
    return (
        <SidebarLayout>
            <Head title="Financial Reports" />
            <div className="p-6 space-y-6">
                <div>
                    <h1 className="text-3xl font-bold text-gray-900 dark:text-white">Financial Reports</h1>
                    <p className="text-gray-600 dark:text-gray-400 mt-1">MANJURI ENTERPRISE — sales, purchase, GST and inventory reporting</p>
                </div>
                <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    {links.map((item) => (
                        <Link
                            key={item.href}
                            href={route(item.href)}
                            className="block p-5 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 hover:border-primary-500 transition-colors"
                        >
                            <h2 className="text-lg font-semibold text-gray-900 dark:text-white">{item.title}</h2>
                            <p className="text-sm text-gray-500 dark:text-gray-400 mt-2">{item.description}</p>
                        </Link>
                    ))}
                </div>
            </div>
        </SidebarLayout>
    );
}