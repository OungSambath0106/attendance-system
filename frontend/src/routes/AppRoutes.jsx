import { lazy, Suspense } from 'react'
import { Link, Navigate, Outlet, Route, Routes } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { LoadingSpinner } from '../components/common/UI'
import { adminLinks, can } from '../components/layout/navigation'
import { useAuth } from '../hooks/useAuth'
import PortalLayout from '../layouts/PortalLayout'
import Login, { home } from '../pages/auth/Login'
import { definitions } from '../pages/admin/catalogDefinitions'

const AdminDashboard = lazy(() => import('../pages/admin/Dashboard'))
const EmployeeDashboard = lazy(() => import('../pages/employee/Dashboard'))
const EmployeeLayout = lazy(() => import('../layouts/EmployeeLayout'))
const EmployeeHistory = lazy(() => import('../pages/employee/History'))
const HolidayCalendar = lazy(() => import('../pages/shared/HolidayCalendar'))
const Catalog = lazy(() => import('../pages/admin/Catalog.jsx'))
const Attendance = lazy(() => import('../pages/shared/AttendanceList'))
const AttendanceDetail = lazy(() => import('../pages/shared/AttendanceList').then(module => ({ default: module.AttendanceDetailPage })))
const Requests = lazy(() => import('../pages/shared/Requests'))
const Profile = lazy(() => import('../pages/employee/Profile'))
const Schedule = lazy(() => import('../pages/employee/Schedule'))
const Notifications = lazy(() => import('../pages/shared/Notifications'))
const OutsideAttendance = lazy(() => import('../pages/shared/OutsideAttendance'))
const OutsideAttendanceDetail = lazy(() => import('../pages/shared/OutsideAttendance').then(module => ({ default: module.OutsideAttendanceDetail })))
const Settings = lazy(() => import('../pages/admin/SystemPages').then(module => ({ default: module.Settings })))
const Permissions = lazy(() => import('../pages/admin/SystemPages').then(module => ({ default: module.Permissions })))
const ActivityLogs = lazy(() => import('../pages/admin/SystemPages').then(module => ({ default: module.ActivityLogs })))

export function ProtectedRoute() {
  const { user } = useAuth()
  if (user === undefined) return <LoadingSpinner />
  if (!user) return <Navigate to="/login" replace />
  return <Outlet />
}

export function PermissionRoute({ permission, children }) {
  const { user } = useAuth()
  return can(user, permission) ? children : <ErrorPage forbidden />
}

function ErrorPage({ forbidden }) {
  const { t } = useTranslation()
  return <section className="panel stack"><h1>{t(forbidden ? 'forbidden' : 'not_found')}</h1><Link to="/">{t('home')}</Link></section>
}

function AdminIndex() {
  const { user } = useAuth()
  if (can(user, 'dashboard.view')) return <AdminDashboard />
  const link = adminLinks.find(([, path, permission]) => path && can(user, permission))
  return link ? <Navigate to={link[1]} replace /> : <ErrorPage forbidden />
}

function Root() {
  const { user } = useAuth()
  return user === undefined ? <LoadingSpinner /> : <Navigate to={user ? home(user) : '/login'} replace />
}

export default function AppRoutes() {
  const gate = (permission, page) => <PermissionRoute permission={permission}>{page}</PermissionRoute>
  return <Suspense fallback={<LoadingSpinner />}><Routes>
    <Route path="/" element={<Root />} />
    <Route path="/login" element={<Login />} />
    <Route path="/change-password" element={<Login change />} />
    <Route element={<ProtectedRoute />}>
      <Route path="admin" element={<PortalLayout admin />}>
        <Route index element={<AdminIndex />} />
        {Object.keys(definitions).map(module => <Route key={module} path={module} element={gate(adminLinks.find(([, path]) => path === module)?.[2], <Catalog key={module} module={module} />)} />)}
        <Route path="holidays/calendar" element={gate('holidays.manage', <HolidayCalendar admin />)} />
        <Route path="attendances" element={gate('attendances.view', <Attendance admin />)} />
        <Route path="attendances/employee/:employeeId" element={gate('attendances.view', <Attendance admin />)} />
        <Route path="attendances/:id" element={gate('attendances.view', <AttendanceDetail />)} />
        <Route path="outside-attendances" element={gate('outside_attendance.view_all', <OutsideAttendance admin />)} />
        <Route path="outside-attendances/:id" element={gate('outside_attendance.view_all', <OutsideAttendanceDetail admin />)} />
        <Route path="reports" element={gate('reports.view', <Attendance admin reporting />)} />
        <Route path="leave-requests" element={gate('leave.review', <Requests admin />)} />
        <Route path="activity-logs" element={gate('audit.view', <ActivityLogs />)} />
        <Route path="settings" element={gate(['settings.manage', 'office-schedule.manage'], <Settings />)} />
        <Route path="permissions" element={gate('roles.manage', <Permissions />)} />
        <Route path="notifications" element={<Notifications />} />
        <Route path="*" element={<ErrorPage />} />
      </Route>
      <Route path="employee" element={<EmployeeLayout />}>
        <Route index element={gate('attendance.self', <EmployeeDashboard />)} />
        <Route path="history" element={gate('attendance.self', <EmployeeHistory />)} />
        <Route path="outside-attendances" element={gate('outside_attendance.view_own', <OutsideAttendance />)} />
        <Route path="outside-attendances/:id" element={gate('outside_attendance.view_own', <OutsideAttendanceDetail />)} />
        <Route path="leave" element={gate('leave.self', <Requests />)} />
        <Route path="profile" element={gate('profile.self', <Profile />)} />
        <Route path="schedule" element={gate('profile.self', <Schedule />)} />
        <Route path="holidays" element={<HolidayCalendar />} />
        <Route path="notifications" element={<Notifications />} />
        <Route path="*" element={<ErrorPage />} />
      </Route>
    </Route>
    <Route path="*" element={<ErrorPage />} />
  </Routes></Suspense>
}
