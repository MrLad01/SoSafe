import axios from 'axios';

export const apiError = (err: unknown, fallback = 'Something went wrong. Please try again.'): string => {
  if (!axios.isAxiosError(err)) return fallback;
  if (!err.response) return 'Cannot reach the server. Check your connection and try again.';

  const d: any = err.response.data;
  if (typeof d === 'string' && d.trim()) return d;      // e.g. the login-limit message
  if (d?.message) return d.message;
  if (d?.error) return d.error;                         // e.g. "Invalid credentials"
  if (d?.errors) {                                      // validation errors
    const first = Object.values(d.errors).flat()[0];
    if (first) return String(first);
  }
  return fallback;
};