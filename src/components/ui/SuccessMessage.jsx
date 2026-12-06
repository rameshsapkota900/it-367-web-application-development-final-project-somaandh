export default function SuccessMessage({ message, className = '' }) {
  if (!message) return null;
  return (
    <p role="status" className={`rounded-[10px] bg-rinse-wash px-4 py-3 text-sm text-rinse-deep ${className}`}>
      {message}
    </p>
  );
}
