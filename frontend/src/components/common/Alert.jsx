import { AlertCircle, CheckCircle2, Info } from 'lucide-react'

const alertStyles = {
  error: {
    container: 'border-red-200 bg-red-50 text-red-800',
    Icon: AlertCircle,
  },
  success: {
    container: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    Icon: CheckCircle2,
  },
  info: {
    container: 'border-slate-200 bg-slate-50 text-slate-700',
    Icon: Info,
  },
}

export function Alert({ variant = 'info', title, children, className = '' }) {
  const { container, Icon } = alertStyles[variant] || alertStyles.info

  return (
    <div className={`flex items-start gap-3 rounded-lg border px-4 py-3 text-sm ${container} ${className}`}>
      <Icon className="mt-0.5 h-4 w-4 shrink-0" />
      <div className="space-y-0.5">
        {title && <p className="font-medium">{title}</p>}
        <div>{children}</div>
      </div>
    </div>
  )
}
