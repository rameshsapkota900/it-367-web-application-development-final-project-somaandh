// One real booking, in the order things happen: a 30-minute washer booked for 09:00.
// The times are the markers, because this is the one true sequence on the page.
const MOMENTS = [
  {
    time: 'Days before',
    title: 'Book your machine',
    text: 'Choose WM-01 at 09:00. It is a 30-minute washer, so your slot runs from 09:00 to 09:30.',
  },
  {
    time: '08:30',
    title: 'Get a reminder',
    text: 'Plans changed? Cancel by now and the slot goes to the next student.',
  },
  {
    time: '08:50 to 09:10',
    title: 'Check in at the machine',
    text: 'Scan the code on WM-01. If your phone is flat, the attendant checks you in.',
  },
  {
    time: '09:30',
    title: 'Collect your laundry',
    text: 'You are told the cycle has finished. Empty the drum so the next booking can start.',
  },
];

export default function BookingTimeline({ tone = 'ink' }) {
  const light = tone === 'light';

  return (
    <ol className="relative space-y-9">
      <span aria-hidden="true" className={`absolute bottom-3 left-[7px] top-3 w-px ${light ? 'bg-white/20' : 'bg-rule'}`} />

      {MOMENTS.map((moment, index) => (
        <li key={moment.title} className="relative pl-10">
          <span
            aria-hidden="true"
            className={`absolute left-0 top-1 h-[15px] w-[15px] rounded-full border-2 border-rinse ${
              index === MOMENTS.length - 1 ? 'bg-rinse' : 'bg-paper'
            }`}
          />
          <p className="text-sm font-semibold tabular-nums text-rinse">{moment.time}</p>
          <h3 className="mt-1 text-lg font-semibold tracking-[-0.01em] text-ink">{moment.title}</h3>
          <p className="mt-1.5 max-w-[46ch] text-[15px] leading-[1.7] text-ink-soft">{moment.text}</p>
        </li>
      ))}
    </ol>
  );
}
