const HOURS = Array.from({ length: 15 }, (_, i) => `${String(i + 8).padStart(2, '0')}:00`);

export default function BusyHeatmap({ grid }) {
  if (!grid) return <p className="text-sm text-ink-soft">No data yet.</p>;

  const max = Math.max(1, ...Object.values(grid).flatMap((hours) => Object.values(hours)));

  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[40rem] border-separate border-spacing-1 text-center text-xs">
        <thead>
          <tr>
            <th><span className="sr-only">Day</span></th>
            {HOURS.map((hour) => <th key={hour} scope="col" className="font-medium text-ink-soft">{hour.slice(0, 2)}</th>)}
          </tr>
        </thead>
        <tbody>
          {Object.entries(grid).map(([day, hours]) => (
            <tr key={day}>
              <th scope="row" className="pr-2 text-left font-medium capitalize text-ink-soft">{day.slice(0, 3)}</th>
              {HOURS.map((hour) => {
                const count = hours[hour] ?? 0;
                const strength = Math.round((count / max) * 100);
                return (
                  <td key={hour} title={`${day} ${hour}: ${count}`} className="h-8 rounded-md tabular-nums"
                    style={{ background: count ? `color-mix(in srgb, var(--color-rinse) ${Math.max(18, strength)}%, white)` : 'var(--color-mist)', color: strength > 55 ? 'white' : 'var(--color-ink)' }}>
                    {count || ''}
                  </td>
                );
              })}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
