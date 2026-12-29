/**
 * Folium SIGB — REST API Client Service
 * Encapsulates HTTP requests: GET, POST, PUT, PATCH, DELETE, OPTIONS
 */

let rawOrigin = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000').trim();
while (rawOrigin.endsWith('/')) {
  rawOrigin = rawOrigin.slice(0, -1);
}
const RAW_API_ORIGIN = rawOrigin.replace(/\/api\/v1$/i, '');

const API_BASE_URL = `${RAW_API_ORIGIN}/api/v1`;

async function request(endpoint, options = {}) {
  const url = `${API_BASE_URL}${endpoint}`;
  const token = localStorage.getItem('folium_token');

  const defaultHeaders = {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  };

  if (token) {
    defaultHeaders['Authorization'] = `Bearer ${token}`;
  }

  const config = {
    ...options,
    headers: {
      ...defaultHeaders,
      ...options.headers,
    },
  };

  if (config.body && typeof config.body === 'object' && !(config.body instanceof FormData)) {
    config.body = JSON.stringify(config.body);
  }

  const response = await fetch(url, config);
  
  if (!response.ok) {
    const errorData = await response.json().catch(() => null);
    const error = new Error(errorData?.message || `HTTP ${response.status}`);
    error.status = response.status;
    error.data = errorData;
    throw error;
  }

  return response.json();
}

export const apiService = {
  /**
   * POST /auth/login - Authenticate user and receive Sanctum bearer token (RF3.1)
   */
  async login(credentials) {
    return request('/auth/login', {
      method: 'POST',
      body: credentials,
    });
  },

  /**
   * POST /auth/register - Public self-registration for readers (always assigns reader role)
   */
  async register(payload) {
    return request('/auth/register', {
      method: 'POST',
      body: payload,
    });
  },

  /**
   * POST /auth/logout - Revoke active Sanctum bearer tokens on server (RF3.1)
   */
  async logout() {
    return request('/auth/logout', {
      method: 'POST',
    });
  },

  /**
   * GET /works - Retrieve catalog works from backend database
   */
  async getWorks(params = {}) {
    const queryString = new URLSearchParams(params).toString();
    const endpoint = queryString ? `/works?${queryString}` : '/works';
    return request(endpoint, { method: 'GET' });
  },

  /**
   * GET /works/:id - Retrieve single work with full WEMI structure
   */
  async getWorkById(id) {
    return request(`/works/${id}`, { method: 'GET' });
  },

  /**
   * POST /works - Create a new Work in the database
   */
  async createWork(workData) {
    return request('/works', {
      method: 'POST',
      body: workData,
    });
  },

  /**
   * PUT /works/:id - Update an existing Work in the database
   */
  async updateWork(id, workData) {
    return request(`/works/${id}`, {
      method: 'PUT',
      body: workData,
    });
  },

  /**
   * PATCH /works/:id - Partial update of a Work field
   */
  async patchWork(id, patchData) {
    return request(`/works/${id}`, {
      method: 'PATCH',
      body: patchData,
    });
  },

  /**
   * DELETE /works/:id - Delete a Work from the database
   */
  async deleteWork(id) {
    return request(`/works/${id}`, {
      method: 'DELETE',
    });
  },

  /**
   * POST /works/:workId/expressions - Add an Expression to a Work (RF1.1)
   */
  async createExpression(workId, data) {
    return request(`/works/${workId}/expressions`, {
      method: 'POST',
      body: data,
    });
  },

  /**
   * PUT /expressions/:id - Update an Expression (RF1.1)
   */
  async updateExpression(id, data) {
    return request(`/expressions/${id}`, {
      method: 'PUT',
      body: data,
    });
  },

  /**
   * DELETE /expressions/:id - Delete an Expression (RF1.1)
   */
  async deleteExpression(id) {
    return request(`/expressions/${id}`, {
      method: 'DELETE',
    });
  },

  /**
   * POST /expressions/:expressionId/manifestations - Add a Manifestation (RF1.1)
   */
  async createManifestation(expressionId, data) {
    return request(`/expressions/${expressionId}/manifestations`, {
      method: 'POST',
      body: data,
    });
  },

  /**
   * PUT /manifestations/:id - Update a Manifestation (RF1.1)
   */
  async updateManifestation(id, data) {
    return request(`/manifestations/${id}`, {
      method: 'PUT',
      body: data,
    });
  },

  /**
   * DELETE /manifestations/:id - Delete a Manifestation (RF1.1)
   */
  async deleteManifestation(id) {
    return request(`/manifestations/${id}`, {
      method: 'DELETE',
    });
  },

  /**
   * POST /manifestations/:manifestationId/items - Add a single physical Item (RF1.1 / RF1.3 / RF1.4)
   */
  async createItem(manifestationId, data) {
    return request(`/manifestations/${manifestationId}/items`, {
      method: 'POST',
      body: data,
    });
  },

  /**
   * POST /manifestations/:manifestationId/items/batch - Batch create N Items with sequential barcodes (US2-02)
   */
  async batchCreateItems(manifestationId, data) {
    return request(`/manifestations/${manifestationId}/items/batch`, {
      method: 'POST',
      body: data,
    });
  },

  /**
   * PUT /items/:id - Update physical Item (RF1.1)
   */
  async updateItem(id, data) {
    return request(`/items/${id}`, {
      method: 'PUT',
      body: data,
    });
  },

  /**
   * DELETE /items/:id - Delete a non-circulating physical Item (RF1.1)
   */
  async deleteItem(id) {
    return request(`/items/${id}`, {
      method: 'DELETE',
    });
  },

  /**
   * OPTIONS /works - CORS preflight check call
   */
  async checkOptions(endpoint = '/works') {
    return request(endpoint, {
      method: 'OPTIONS',
    });
  },

  /**
   * GET /branches - Fetch list of library branches
   */
  async getBranches() {
    return request('/branches', { method: 'GET' });
  },

  /**
   * GET /branches/:id - Fetch single branch details with inventory
   */
  async getBranchById(id) {
    return request(`/branches/${id}`, { method: 'GET' });
  },

  /**
   * POST /branches - Create a new branch
   */
  async createBranch(branchData) {
    return request('/branches', {
      method: 'POST',
      body: branchData,
    });
  },

  /**
   * PUT /branches/:id - Update branch details
   */
  async updateBranch(id, branchData) {
    return request(`/branches/${id}`, {
      method: 'PUT',
      body: branchData,
    });
  },

  /**
   * DELETE /branches/:id - Delete a branch
   */
  async deleteBranch(id) {
    return request(`/branches/${id}`, {
      method: 'DELETE',
    });
  },

  /**
   * GET /languages - Fetch list of active languages
   */
  async getLanguages() {
    return request('/languages', { method: 'GET' });
  },

  /**
   * GET /transfers - Fetch transfer requests (scoped by role/branch on backend)
   */
  async getTransfers(params = {}) {
    const cleanParams = Object.fromEntries(
      Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== '')
    );
    const queryString = new URLSearchParams(cleanParams).toString();
    const endpoint = queryString ? `/transfers?${queryString}` : '/transfers';
    return request(endpoint, { method: 'GET' });
  },

  /**
   * POST /transfers - Request Interlibrary Loan (ILL) transfer (RF5.2)
   */
  async createTransfer(transferData) {
    return request('/transfers', {
      method: 'POST',
      body: transferData,
    });
  },

  /**
   * POST /transfers/:id/receive - Confirm receipt of an in-transit transfer (RF5.3)
   */
  async receiveTransfer(id, payload = {}) {
    return request(`/transfers/${id}/receive`, {
      method: 'POST',
      body: payload,
    });
  },

  /**
   * POST /transfers/:id/mark-lost - Declare transit loss / incident (RF5.6 / US4-04)
   */
  async markTransferLost(id, payload) {
    return request(`/transfers/${id}/mark-lost`, {
      method: 'POST',
      body: payload,
    });
  },

  /**
   * POST /loans - Create local physical loan
   */
  async createLoan(loanData) {
    return request('/loans', {
      method: 'POST',
      body: loanData,
    });
  },

  /**
   * POST /loans/return - Return an active loan by item barcode (RF2.5 / US3-03 / US3-04)
   */
  async returnLoan(returnData) {
    return request('/loans/return', {
      method: 'POST',
      body: returnData,
    });
  },

  /**
   * GET /reservations - Fetch reservations (scope=mine for reader, scope=staff for circulation queue)
   */
  async getReservations(params = {}) {
    const cleanParams = Object.fromEntries(
      Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== '')
    );
    const queryString = new URLSearchParams(cleanParams).toString();
    const endpoint = queryString ? `/reservations?${queryString}` : '/reservations';
    return request(endpoint, { method: 'GET' });
  },

  /**
   * POST /reservations - Join Work-level reservation queue (RF2.4 / US3-02)
   */
  async createReservation(payload) {
    return request('/reservations', {
      method: 'POST',
      body: payload,
    });
  },

  /**
   * DELETE /reservations/:id - Cancel active reservation
   */
  async cancelReservation(id) {
    return request(`/reservations/${id}`, {
      method: 'DELETE',
    });
  },

  /**
   * GET /notifications - Fetch authenticated user's in-app notifications inbox
   */
  async getNotifications() {
    return request('/notifications', { method: 'GET' });
  },

  /**
   * POST /notifications/:id/read - Mark single notification as read
   */
  async markNotificationRead(id) {
    return request(`/notifications/${id}/read`, { method: 'POST' });
  },

  /**
   * POST /notifications/read-all - Mark all notifications as read
   */
  async markAllNotificationsRead() {
    return request('/notifications/read-all', { method: 'POST' });
  },

  /**
   * GET /users - Fetch user list (Admin only)
   */
  async getUsers() {
    return request('/users', { method: 'GET' });
  },

  /**
   * POST /users - Create a new user (Admin only)
   */
  async createUser(userData) {
    return request('/users', {
      method: 'POST',
      body: userData,
    });
  },

  /**
   * PUT /users/:id - Update user details and roles (Admin only)
   */
  async updateUser(id, userData) {
    return request(`/users/${id}`, {
      method: 'PUT',
      body: userData,
    });
  },

  /**
   * DELETE /users/:id - Delete / revoke user (Admin only)
   */
  async deleteUser(id) {
    return request(`/users/${id}`, {
      method: 'DELETE',
    });
  },

  /**
   * GET /roles - Fetch system roles
   */
  async getRoles() {
    return request('/roles', { method: 'GET' });
  }
};
