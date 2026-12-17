import { Card, CardBody } from './Card'

export function EmptyState({ icon: Icon, title, description, action }) {
  return (
    <Card>
      <CardBody className="flex flex-col items-center justify-center py-12 text-center">
        {Icon && (
          <div className="mb-3 flex h-12 w-12 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 text-slate-500">
            <Icon className="h-6 w-6" />
          </div>
        )}
        <h3 className="text-base font-semibold text-slate-900">{title}</h3>
        <p className="mt-1 max-w-md text-sm text-slate-500">{description}</p>
        {action && <div className="mt-5">{action}</div>}
      </CardBody>
    </Card>
  )
}
