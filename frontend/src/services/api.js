import axios from "axios";

const CSRF_STORAGE_KEY = "auth_csrf_token";

const API = axios.create({
  baseURL: "http://localhost/system-enrollment/backend/",
  withCredentials: true,
});

let csrfToken = sessionStorage.getItem(CSRF_STORAGE_KEY) || "";

export const setAdminCsrfToken = (token) => {
  csrfToken = token || "";
  if (csrfToken) {
    sessionStorage.setItem(CSRF_STORAGE_KEY, csrfToken);
  } else {
    sessionStorage.removeItem(CSRF_STORAGE_KEY);
  }
};

API.interceptors.request.use((config) => {
  const method = (config.method || "get").toLowerCase();
  const shouldAttachCsrf = ["post", "put", "patch", "delete"].includes(method);

  if (shouldAttachCsrf && csrfToken) {
    config.headers = config.headers || {};
    config.headers["X-CSRF-Token"] = csrfToken;
  }

  return config;
});

export const createEnrollmentWithPhoto = (formData) =>
  API.post("enroll.php", formData);

export const createEnrollment = (data) =>
  API.post("enroll.php", data);

export const trackEnrollment = (data) =>
  API.post("track_enrollment.php", data, { withCredentials: false });

export const resendVerificationEmail = (data) =>
  API.post("resend_verification.php", data, { withCredentials: false });

export const verifyEnrollmentEmail = (token) =>
  API.get("verify_email.php", {
    params: { token },
    withCredentials: false,
  });

export const getPublicStats = () =>
  API.get("public_stats.php", { withCredentials: false });

export const getEnrollments = (params = {}) =>
  API.get("get_enrollments.php", { params });

export const getAdminStats = () => API.get("admin_stats.php");

export const updateStatus = (data) => API.post("update_status.php", data);

export const login = (data) => API.post("login.php", data);

export const registerStudent = (data) =>
  API.post("register.php", data);

export const sendRegistrationCode = (data) =>
  API.post("send_registration_code.php", data, { withCredentials: false });

export const verifyRegistrationCode = (data) =>
  API.post("verify_registration_code.php", data, { withCredentials: false });

export const resendAccountVerification = (data) =>
  API.post("resend_account_verification.php", data, { withCredentials: false });

export const verifyAccountEmail = (token) =>
  API.get("verify_account.php", {
    params: { token },
    withCredentials: false,
  });

export const getSession = async () => {
  const response = await API.get("session.php");
  const token = response?.data?.data?.csrf_token;
  if (token) {
    setAdminCsrfToken(token);
  }
  return response;
};

export const logout = async () => {
  const response = await API.post("logout.php");
  setAdminCsrfToken("");
  return response;
};

// Backward-compatible wrappers used by older pages.
export const adminLogin = (data) =>
  login({ role: "admin", identifier: data.username, password: data.password });

export const getAdminSession = async () => {
  return getSession();
};

export const adminLogout = async () => {
  return logout();
};
