import { usePage } from '@inertiajs/react';

/**
 * Text-only company branding (no graphical logo).
 */
export default function CompanyLogo({ className = '', alt = 'MANJURI ENTERPRISE', as: Component = 'div' }) {
    const companyName =
        usePage().props.companySettings?.company_name ||
        'MANJURI ENTERPRISE';

    return (
        <Component
            className={`font-bold tracking-wide text-primary-800 dark:text-primary-200 ${className}`}
            aria-label={alt || companyName}
            title={companyName}
        >
            {companyName}
        </Component>
    );
}
