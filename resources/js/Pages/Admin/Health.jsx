import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Mail, RefreshCw } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import AdminHealthPanel from '../../Components/kit/AdminHealthPanel';

/** System health (DECISIONS 86): the kit's checks and GenAlpha's, counts only, never a name. */
export default function Health({ report }) {
    const [running, setRunning] = useState(false);
    const run = () => router.reload({ only: ['report'], onStart: () => setRunning(true), onFinish: () => setRunning(false) });
    const testEmail = () => router.post('/admin/health/test-email', {}, { preserveScroll: true });
    const counts = Object.values(report.checks);
    const errors = counts.filter((c) => c.status === 'error').length;
    const warnings = counts.filter((c) => c.status === 'warning').length;

    return (
        <AdminLayout
            title="System health"
            eyebrow="Is everything the event needs working? Run this before the day and on the morning. Red means fix it; amber means look at it."
            summary={[
                { label: 'Checks', value: counts.length, color: '#006D99' },
                { label: 'Need fixing', value: errors, hint: errors ? 'red below' : 'none', color: '#A3271B' },
                { label: 'To look at', value: warnings, hint: warnings ? 'amber below' : 'none', color: '#8A5A00' },
            ]}
            toolbar={[
                { id: 'run', label: running ? 'Checking…' : 'Run again', icon: RefreshCw, onClick: run, disabled: running },
                { id: 'email', label: 'Email me a test', icon: Mail, onClick: testEmail },
            ]}
        >
            <AdminHealthPanel report={report} onRun={run} running={running} countsTitle="The event so far" />
        </AdminLayout>
    );
}
