{
    const order = new Intl.Collator('en', { numeric: true, sensitivity: 'base' });
    window.sortBreedingRecords = (records, value, direction) => records
        .map(record => ({ record, value: value(record) }))
        .sort((a, b) => {
            const aBlank = a.value == null || a.value === '';
            const bBlank = b.value == null || b.value === '';
            if (aBlank !== bBlank) return Number(aBlank) - Number(bBlank);
            return (direction === 'desc' ? -1 : 1) * order.compare(String(a.value ?? ''), String(b.value ?? ''));
        }).map(item => item.record);
}
