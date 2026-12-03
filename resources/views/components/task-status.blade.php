@props(['status'])

<span @class([
    'inline-flex w-fit rounded-full px-2.5 py-1 text-xs font-bold',
    'bg-green-100 text-green-900' => in_array($status, ['Published', 'Active', 'Approved'], true),
    'bg-red-100 text-red-900' => $status === 'Overdue',
    'bg-orange-soft text-orange-950' => in_array($status, ['Draft', 'Pending review'], true),
    'bg-purple-100 text-purple-950' => $status === 'Revision required',
    'bg-slate-100 text-slate-700' => $status === 'Closed',
])>{{ $status }}</span>
