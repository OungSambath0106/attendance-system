const text = (key, options = {}) => ({ key, ...options })
const select = (key, options) => ({ key, options })
const note = key => text(key, { type: 'textarea', optional: true })
const check = key => text(key, { type: 'checkbox', default: true })
const reference = (key, resource, optional = false) => ({ key, resource, optional })

export const definitions = {
  employees: { title: 'employees', fields: [
    text('employee_code'), text('name'), text('full_name_kh', { optional: true }), text('email', { type: 'email' }),
    text('password', { type: 'password', createOnly: true, minLength: 8 }), text('phone', { optional: true }),
    reference('department_id', 'departments'), reference('position_id', 'positions'), reference('branch_id', 'branches'),
    text('joining_date', { type: 'date' }), text('employment_end_date', { type: 'date', optional: true }),
    select('employment_type', ['full_time', 'part_time', 'intern', 'contract']), select('status', ['active', 'inactive', 'resigned']),
  ] },
  departments: { fields: [text('name'), text('code'), note('description'), check('is_active')] },
  positions: { fields: [text('name'), reference('department_id', 'departments'), note('description'), check('is_active')] },
  branches: { fields: [text('name'), text('code'), text('address'), text('timezone', { default: 'Asia/Phnom_Penh' }), check('is_active')] },
  'allowed-networks': { title: 'networks', fields: [text('name'), reference('branch_id', 'branches'), text('ip_address'), note('description')] },
  'outside-purposes': { title: 'outside_purposes', fields: [text('name'), text('name_kh', { optional: true }), note('description')] },
  'leave-types': { title: 'leave_types', fields: [text('name'), text('default_days_per_year', { type: 'number', min: 0, step: '0.5', optional: true }), check('is_paid'), check('is_active'), note('description')] },
  holidays: { fields: [text('name'), reference('branch_id', 'branches', true), text('holiday_date', { type: 'date' }), select('type', ['public', 'company', 'special']), note('description')] },
  roles: { fields: [text('name')] },
}

export const protectedRoles = ['employee', 'hr_admin', 'super_admin']
