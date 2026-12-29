import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { apiService } from '../api';

describe('apiService HTTP client and origin normalization', () => {
  const fetchMock = vi.fn();

  beforeEach(() => {
    localStorage.clear();
    fetchMock.mockReset();
    vi.stubGlobal('fetch', fetchMock);
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('sends Authorization header when token is stored and parses JSON response', async () => {
    localStorage.setItem('folium_token', 'test-jwt-token');
    fetchMock.mockResolvedValue({
      ok: true,
      json: async () => ({ status: 'success', data: [] })
    });

    const result = await apiService.getWorks({ q: 'Rayuela' });

    expect(result).toEqual({ status: 'success', data: [] });
    expect(fetchMock).toHaveBeenCalledTimes(1);
    const [url, config] = fetchMock.mock.calls[0];
    expect(url).toContain('/api/v1/works');
    expect(url).toContain('q=Rayuela');
    expect(config.headers.Authorization).toBe('Bearer test-jwt-token');
  });

  it('serializes JSON body on POST requests and omits Authorization without token', async () => {
    fetchMock.mockResolvedValue({
      ok: true,
      json: async () => ({ status: 'ok', token: 'abc' })
    });

    await apiService.login({ email: 'reader@folium.org', password: 'secret' });

    const [url, config] = fetchMock.mock.calls[0];
    expect(url).toContain('/api/v1/auth/login');
    expect(config.method).toBe('POST');
    expect(config.headers.Authorization).toBeUndefined();
    expect(config.body).toBe(JSON.stringify({ email: 'reader@folium.org', password: 'secret' }));
  });

  it('throws structured error with status and payload on non-ok response', async () => {
    fetchMock.mockResolvedValue({
      ok: false,
      status: 422,
      json: async () => ({ message: 'Datos inválidos', errors: { email: ['Inválido'] } })
    });

    await expect(apiService.login({ email: 'bad', password: '' })).rejects.toMatchObject({
      message: 'Datos inválidos',
      status: 422
    });
  });

  it('falls back to HTTP status message when error body is not valid JSON', async () => {
    fetchMock.mockResolvedValue({
      ok: false,
      status: 500,
      json: async () => {
        throw new Error('Unexpected end of JSON');
      }
    });

    await expect(apiService.getBranches()).rejects.toMatchObject({
      message: 'HTTP 500',
      status: 500
    });
  });
});
