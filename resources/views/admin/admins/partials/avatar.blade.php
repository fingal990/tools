{{-- 员工头像（姓名首字）。@include('admin.admins.partials.avatar', ['account' => $account, 'size' => 'h-9 w-9 text-xs']) --}}
<span @class([
    'flex shrink-0 items-center justify-center rounded-xl font-extrabold text-white',
    $size ?? 'h-9 w-9 text-xs',
    'bg-gradient-to-br from-sky-400 to-indigo-500' => $account->is_active,
    'bg-slate-300' => ! $account->is_active,
])>{{ mb_strtoupper(mb_substr($account->name, 0, 1)) }}</span>
