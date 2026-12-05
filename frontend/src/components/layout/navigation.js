import { Activity, Bell, Building2, CalendarClock, CalendarDays, ClipboardList, FileChartColumn, ShieldCheck, Home, Network, Settings, Shield, Users, Briefcase, MapPin, UserRound } from 'lucide-react'

export const adminLinks = [
  ['dashboard', '', 'dashboard.view', Home],
  ['employees', 'employees', 'employees.manage', Users],
  ['departments', 'departments', 'departments.manage', Building2],
  ['positions', 'positions', 'positions.manage', Briefcase],
  ['branches', 'branches', 'branches.manage', MapPin],
  ['attendance', 'attendances', 'attendances.view', ClipboardList],
  ['outside_attendance', 'outside-attendances', 'outside_attendance.view_all', MapPin],
  ['outside_purposes', 'outside-purposes', 'outside_purposes.view', Briefcase],
  ['networks', 'allowed-networks', 'networks.view', Network],
  ['leave_requests', 'leave-requests', 'leave.review', CalendarDays],
  ['leave_types', 'leave-types', 'leave-types.manage', ClipboardList],
  ['holidays', 'holidays', 'holidays.manage', CalendarDays],
  ['reports', 'reports', 'reports.view', FileChartColumn],
  ['roles', 'roles', 'roles.manage', Shield],
  ['permissions', 'permissions', 'roles.manage', ShieldCheck],
  ['activity', 'activity-logs', 'audit.view', Activity],
  ['settings', 'settings', ['settings.manage', 'office-schedule.manage'], Settings],
]
export const employeeLinks = [
  ['home', '', 'attendance.self', Home],
  ['history', 'history', 'attendance.self', ClipboardList],
  ['leave', 'leave', 'leave.self', CalendarDays],
  ['profile', 'profile', 'profile.self', UserRound],
  ['schedule', 'schedule', 'profile.self', CalendarClock],
  ['holidays', 'holidays', null, CalendarDays],
  ['outside_attendance', 'outside-attendances', 'outside_attendance.view_own', MapPin],
  ['notifications', 'notifications', null, Bell],
]
export const can = (user, permission) => !permission || (Array.isArray(permission) ? permission.some(item => user?.permissions?.includes(item)) : user?.permissions?.includes(permission))
