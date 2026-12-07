const WEEK_DAYS = [
    { id: 0, label: 'Dom' },
    { id: 1, label: 'Seg' },
    { id: 2, label: 'Ter' },
    { id: 3, label: 'Qua' },
    { id: 4, label: 'Qui' },
    { id: 5, label: 'Sex' },
    { id: 6, label: 'Sáb' },
];

export default function ScheduleEditor({ windows = [], onChange, title = 'Horários de Disponibilidade' }) {
    const safeWindows = Array.isArray(windows) ? windows : [];

    const addWindow = () => {
        onChange([
            ...safeWindows,
            { days: [1, 2, 3, 4, 5], start: '11:00', end: '14:30' },
        ]);
    };

    const removeWindow = (idx) => {
        onChange(safeWindows.filter((_, i) => i !== idx));
    };

    const toggleDay = (idx, dayId) => {
        onChange(
            safeWindows.map((win, i) => {
                if (i !== idx) return win;
                const current = Array.isArray(win.days) ? win.days : [];
                const nextDays = current.includes(dayId)
                    ? current.filter((d) => d !== dayId)
                    : [...current, dayId].sort((a, b) => a - b);
                return { ...win, days: nextDays };
            })
        );
    };

    const updateTime = (idx, field, value) => {
        onChange(
            safeWindows.map((win, i) => (i === idx ? { ...win, [field]: value } : win))
        );
    };

    return (
        <div className="p-3 rounded-xl border border-border-subtle bg-surface space-y-2.5">
            <div className="flex items-center justify-between gap-2">
                <div>
                    <p className="text-xs font-bold text-text-main flex items-center gap-1.5">
                        <span className="material-symbols-outlined text-[15px] text-purple-600">schedule</span>
                        {title}
                    </p>
                    <p className="text-[11px] text-text-muted">
                        Sem restrições = visível durante todo o horário da loja.
                    </p>
                </div>
                <button
                    type="button"
                    onClick={addWindow}
                    className="h-7 px-2.5 rounded-lg bg-purple-500/10 hover:bg-purple-500/20 text-purple-600 dark:text-purple-400 text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer shrink-0"
                >
                    <span className="material-symbols-outlined text-[14px]">add</span>
                    + Janela
                </button>
            </div>

            {safeWindows.length === 0 ? (
                <p className="text-[11px] text-text-muted italic px-1">Disponível sempre que a loja estiver aberta.</p>
            ) : (
                <div className="space-y-2.5">
                    {safeWindows.map((win, idx) => (
                        <div key={idx} className="p-2.5 rounded-lg bg-surface-card border border-border-subtle space-y-2">
                            <div className="flex items-center justify-between gap-2 flex-wrap">
                                <div className="flex items-center gap-1 flex-wrap">
                                    {WEEK_DAYS.map((day) => {
                                        const active = Array.isArray(win.days) && win.days.includes(day.id);
                                        return (
                                            <button
                                                key={day.id}
                                                type="button"
                                                onClick={() => toggleDay(idx, day.id)}
                                                className={`px-2 py-0.5 rounded text-[10px] font-bold border transition-colors cursor-pointer ${
                                                    active
                                                        ? 'bg-purple-600 border-purple-600 pf-keep-white text-white'
                                                        : 'bg-surface border-border-subtle text-text-muted hover:text-text-main'
                                                }`}
                                            >
                                                {day.label}
                                            </button>
                                        );
                                    })}
                                </div>
                                <button
                                    type="button"
                                    onClick={() => removeWindow(idx)}
                                    className="text-text-muted hover:text-red-500 p-0.5 cursor-pointer"
                                    title="Remover janela"
                                >
                                    <span className="material-symbols-outlined text-[15px]">delete</span>
                                </button>
                            </div>

                            <div className="flex items-center gap-2 text-xs">
                                <span className="text-[11px] text-text-muted">Das</span>
                                <input
                                    type="time"
                                    value={win.start || '11:00'}
                                    onChange={(e) => updateTime(idx, 'start', e.target.value)}
                                    className="bg-surface border border-border-subtle rounded-lg px-2 h-7 text-xs text-text-main"
                                />
                                <span className="text-[11px] text-text-muted">às</span>
                                <input
                                    type="time"
                                    value={win.end || '14:30'}
                                    onChange={(e) => updateTime(idx, 'end', e.target.value)}
                                    className="bg-surface border border-border-subtle rounded-lg px-2 h-7 text-xs text-text-main"
                                />
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}
