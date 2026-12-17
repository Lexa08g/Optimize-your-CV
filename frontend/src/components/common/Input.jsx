export function Input({
  label,
  id,
  error,
  hint,
  className = '',
  ...props
}) {
  const errorMessage = Array.isArray(error) ? error[0] : error

  return (
    <div className="space-y-1.5">
      {label && (
        <label htmlFor={id} className="block text-sm font-medium text-slate-700">
          {label}
        </label>
      )}
      <input
        id={id}
        className={`w-full rounded-lg border bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 transition-colors focus:outline-none focus:ring-2 focus:ring-slate-900/10 ${
          errorMessage
            ? 'border-red-400 focus:border-red-500'
            : 'border-slate-300 focus:border-slate-500'
        } ${className}`}
        {...props}
      />
      {hint && !errorMessage && <p className="text-xs text-slate-500">{hint}</p>}
      {errorMessage && <p className="text-xs text-red-600">{errorMessage}</p>}
    </div>
  )
}
