import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

export default function SearchableSelect({
    options = [],
    value = '',
    onChange,
    placeholder = 'Search...',
    disabled = false,
    loading = false,
    required = false,
    className = '',
    emptyMessage = 'No options available.',
    onFocus,
}) {
    const rootRef = useRef(null);
    const inputRef = useRef(null);
    const menuRef = useRef(null);
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [activeIndex, setActiveIndex] = useState(0);
    const [position, setPosition] = useState(null);

    const selected = options.find((option) => String(option.value) === String(value));
    const filteredOptions = useMemo(() => {
        const search = query.trim().toLocaleLowerCase();
        if (!search) return options;
        return options.filter((option) => `${option.label} ${option.searchText || ''}`.toLocaleLowerCase().includes(search));
    }, [options, query]);

    useEffect(() => {
        if (!open) setQuery(selected?.label || '');
    }, [open, selected?.label]);

    useLayoutEffect(() => {
        if (!open || !inputRef.current) return undefined;

        const updatePosition = () => {
            const rect = inputRef.current.getBoundingClientRect();
            const below = window.innerHeight - rect.bottom;
            const above = rect.top;
            const placeAbove = below < 220 && above > below;
            const maxHeight = Math.max(120, Math.min(256, (placeAbove ? above : below) - 8));
            const width = Math.min(rect.width, window.innerWidth - 16);
            setPosition({
                left: Math.min(Math.max(8, rect.left), window.innerWidth - width - 8),
                width,
                top: placeAbove ? undefined : rect.bottom + 4,
                bottom: placeAbove ? window.innerHeight - rect.top + 4 : undefined,
                maxHeight,
            });
        };

        updatePosition();
        window.addEventListener('resize', updatePosition);
        window.addEventListener('scroll', updatePosition, true);
        return () => {
            window.removeEventListener('resize', updatePosition);
            window.removeEventListener('scroll', updatePosition, true);
        };
    }, [open]);

    useEffect(() => {
        if (!open) return undefined;
        const closeOnOutsideClick = (event) => {
            if (!rootRef.current?.contains(event.target) && !menuRef.current?.contains(event.target)) {
                setOpen(false);
            }
        };
        document.addEventListener('mousedown', closeOnOutsideClick);
        return () => document.removeEventListener('mousedown', closeOnOutsideClick);
    }, [open]);

    useEffect(() => setActiveIndex(0), [query, options]);

    useEffect(() => {
        menuRef.current?.querySelector('[data-active="true"]')?.scrollIntoView({ block: 'nearest' });
    }, [activeIndex]);

    const choose = (option) => {
        setQuery(option.label);
        setOpen(false);
        onChange?.(String(option.value));
    };

    const handleKeyDown = (event) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            const firstOpen = !open;
            setOpen(true);
            setActiveIndex((index) => firstOpen ? 0 : Math.min(index + 1, Math.max(filteredOptions.length - 1, 0)));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setOpen(true);
            setActiveIndex((index) => Math.max(index - 1, 0));
        } else if (event.key === 'Enter' && open && filteredOptions[activeIndex]) {
            event.preventDefault();
            choose(filteredOptions[activeIndex]);
        } else if (event.key === 'Escape') {
            setOpen(false);
        }
    };

    const menu = open && position && typeof document !== 'undefined' ? createPortal(
        <div
            ref={menuRef}
            role="listbox"
            className="fixed z-[10000] overflow-y-auto rounded-md border border-gray-300 bg-white py-1 shadow-xl dark:border-gray-600 dark:bg-gray-800"
            style={{ left: position.left, width: position.width, top: position.top, bottom: position.bottom, maxHeight: position.maxHeight }}
        >
            {loading ? (
                <div className="px-3 py-2 text-sm text-gray-500 dark:text-gray-300">Loading...</div>
            ) : filteredOptions.length ? filteredOptions.map((option, index) => (
                <button
                    key={option.value}
                    type="button"
                    role="option"
                    aria-selected={String(option.value) === String(value)}
                    data-active={index === activeIndex}
                    className={`block w-full px-3 py-2 text-left text-sm text-gray-800 dark:text-gray-100 ${index === activeIndex ? 'bg-primary-50 dark:bg-gray-700' : 'hover:bg-gray-50 dark:hover:bg-gray-700'}`}
                    onMouseEnter={() => setActiveIndex(index)}
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => choose(option)}
                >
                    {option.label}
                </button>
            )) : (
                <div className="px-3 py-2 text-sm text-gray-500 dark:text-gray-300">
                    {options.length ? 'No matching results.' : emptyMessage}
                </div>
            )}
        </div>,
        document.body
    ) : null;

    return (
        <div ref={rootRef} className="w-full">
            <input
                ref={inputRef}
                type="text"
                role="combobox"
                aria-autocomplete="list"
                aria-expanded={open}
                aria-haspopup="listbox"
                aria-label={placeholder}
                value={open ? query : (selected?.label || '')}
                placeholder={placeholder}
                disabled={disabled}
                required={required}
                className={`w-full rounded-md border border-gray-300 bg-white px-2 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 disabled:bg-gray-100 dark:border-gray-600 dark:bg-gray-700 dark:text-white dark:disabled:bg-gray-800 ${className}`}
                onFocus={() => {
                    setQuery('');
                    setOpen(true);
                    onFocus?.();
                }}
                onClick={() => setOpen(true)}
                onChange={(event) => {
                    setQuery(event.target.value);
                    setOpen(true);
                }}
                onKeyDown={handleKeyDown}
                onBlur={() => {
                    window.setTimeout(() => setOpen(false), 100);
                }}
            />
            {menu}
        </div>
    );
}