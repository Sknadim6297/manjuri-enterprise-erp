import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import ReportFilters, { formatInr } from '@/Components/Reports/ReportFilters';
import { route } from '@/utils/route';

export default function Ledger({ filters, filterOptions, partyType = 'customer', partyId = '', ledger = {} }) {
    const [type, setType] = useState(partyType);
    const [party, setParty] = useState(partyId || '');

    const loadLedger = (e) => {
        e.preventDefault();
        router.get(route('reports.ledger'), {
            ...filters,
            party_type: type,
            party_id: party,
        }, { preserveState: true });
    };

    const parties = type === 'customer' ? filterOptions.customers : filterOptions.vendors;

    return (
        <SidebarLayout>
            <Head title="Party Ledger" />
            <div className="p-6 space-y-6">
                <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Party Ledger</h1>
                <ReportFilters filters={filters} filterOptions={filterOptions} targetRoute="reports.ledger" extra={{ party_type: type, party_id: party }} />
                <form onSubmit={loadLedger} className="flex flex-wrap gap-3 items-end bg-white dark:bg-gray-800 p-4 rounded-xl border dark:border-gray-700">
                    <div>
                        <label className="text-sm block mb-1">Party Type</label>
                        <select value={type} onChange={(e) => setType(e.target.value)} className="rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700">
                            <option value="customer">Customer</option>
                            <option value="vendor">Vendor</option>
                        </select>
                    </div>
                    <div>
                        <label className="text-sm block mb-1">Party</label>
                        <select value={party} onChange={(e) => setParty(e.target.value)} className="rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 min-w-[200px]" required>
                            <option value="">Select</option>
                            {(parties || []).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                        </select>
                    </div>
                    <button type="submit" className="px-4 py-2 bg-primary-600 text-white rounded-lg">Load</button>
                    {ledger.party ? (
                        <button
                            type="button"
                            className="px-4 py-2 border rounded-lg dark:border-gray-600"
                            onClick={() => {
                                const q = new URLSearchParams({ ...filters, party_type: type, party_id: party });
                                window.location.href = `${route('reports.ledger.export')}?${q}`;
                            }}
                        >
                            Export
                        </button>
                    ) : null}
                </form>
                {ledger.party ? (
                    <div className="bg-white dark:bg-gray-800 rounded-xl border dark:border-gray-700 p-4 space-y-3">
                        <p className="font-semibold">{ledger.party.name}</p>
                        <p className="text-sm text-gray-500">Opening: {formatInr(ledger.opening_balance)} | Closing: {formatInr(ledger.closing_balance)} | Outstanding: {formatInr(ledger.outstanding)}</p>
                        <table className="min-w-full text-sm">
                            <thead>
                                <tr className="text-left border-b dark:border-gray-700">
                                    <th className="py-2">Date</th>
                                    <th className="py-2">Type</th>
                                    <th className="py-2">Reference</th>
                                    <th className="py-2">Debit</th>
                                    <th className="py-2">Credit</th>
                                    <th className="py-2">Balance</th>
                                </tr>
                            </thead>
                            <tbody>
                                {(ledger.entries || []).map((row, i) => (
                                    <tr key={i} className="border-b dark:border-gray-700">
                                        <td className="py-2">{row.date}</td>
                                        <td className="py-2">{row.type}</td>
                                        <td className="py-2">{row.reference}</td>
                                        <td className="py-2">{formatInr(row.debit)}</td>
                                        <td className="py-2">{formatInr(row.credit)}</td>
                                        <td className="py-2">{formatInr(row.balance)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : null}
            </div>
        </SidebarLayout>
    );
}