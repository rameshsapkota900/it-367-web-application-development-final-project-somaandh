export const ROLE = {
  STUDENT: 'student',
  STAFF: 'staff',
  ADMIN: 'admin',
};

export const ROLE_HOME = {
  [ROLE.STUDENT]: '/dashboard',
  [ROLE.STAFF]: '/staff',
  [ROLE.ADMIN]: '/admin',
};

export const homePathFor = (role) => ROLE_HOME[role] || '/';
