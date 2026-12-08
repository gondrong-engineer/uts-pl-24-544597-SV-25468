import { describe, expect, it, vi } from 'vitest';
import { useFavorites } from './useFavorites';

const list = (ids) => ({ data: { data: ids.map((id) => ({ id, name: `Produk ${id}`, sku: `DEMO-${id}` })), meta: { count: ids.length, limit: 3 } } });
const client = () => ({ get: vi.fn(), post: vi.fn(), delete: vi.fn() });

describe('favorit dari API', () => {
  it('memuat ulang daftar tersimpan tanpa localStorage', async () => {
    const api = client();
    api.get.mockResolvedValue(list([3, 1]));
    const state = useFavorites(api);
    await state.loadFavorites();
    expect(api.get).toHaveBeenCalledWith('/favorites');
    expect(state.favorites.value.map((p) => p.id)).toEqual([3, 1]);
    expect(state.ready.value).toBe(true);
    expect(state.limit.value).toBe(3);
    expect(state.isFavorite(3)).toBe(true);
    expect(state.isFavorite(2)).toBe(false);
  });

  it('mengirim produk keempat ke backend dan menampilkan penolakan 422 tanpa menambah daftar', async () => {
    const api = client();
    api.get.mockResolvedValue(list([1, 2, 3]));
    api.post.mockRejectedValue({ response: { status: 422, data: { code: 'favorite_limit_reached', message: 'Maksimal 3 produk favorit per pengguna.' } } });
    const state = useFavorites(api);
    await state.loadFavorites();
    await state.toggleFavorite(4);
    expect(api.post).toHaveBeenCalledWith('/products/4/favorite');
    expect(state.actionError.value).toBe('Maksimal 3 produk favorit per pengguna.');
    expect(state.favorites.value.map((p) => p.id)).toEqual([1, 2, 3]);
    expect(state.message.value).toBe('');
    expect(state.busy.value).toBe(false);
  });

  it('menghapus favorit lewat DELETE 204 lalu menggunakan slot untuk produk lain', async () => {
    const api = client();
    api.get.mockResolvedValueOnce(list([1, 2, 3])).mockResolvedValueOnce(list([2, 3])).mockResolvedValueOnce(list([2, 3, 4]));
    api.delete.mockResolvedValue({ status: 204 });
    api.post.mockResolvedValue({ status: 201 });
    const state = useFavorites(api);
    await state.loadFavorites();
    await state.toggleFavorite(1);
    expect(api.delete).toHaveBeenCalledWith('/products/1/favorite');
    expect(state.isFavorite(1)).toBe(false);
    expect(state.message.value).toBe('Produk dihapus dari favorit.');
    await state.toggleFavorite(4);
    expect(api.post).toHaveBeenCalledWith('/products/4/favorite');
    expect(state.favorites.value.map((p) => p.id)).toEqual([2, 3, 4]);
    expect(state.message.value).toBe('Produk ditambahkan ke favorit.');
  });

  it('menyelaraskan daftar sesudah 409 akibat perubahan dari tab lain', async () => {
    const api = client();
    api.get.mockResolvedValueOnce(list([])).mockResolvedValueOnce(list([1]));
    api.post.mockRejectedValue({ response: { status: 409, data: { message: 'Produk sudah ada di favorit Anda.' } } });
    const state = useFavorites(api);
    await state.loadFavorites();
    await state.toggleFavorite(1);
    expect(state.isFavorite(1)).toBe(true);
    expect(state.actionError.value).toBe('Produk sudah ada di favorit Anda.');
  });

  it('menolak klik berulang selama request berjalan', async () => {
    const api = client();
    api.get.mockResolvedValue(list([]));
    let finish;
    api.post.mockImplementation(() => new Promise((resolve) => { finish = resolve; }));
    const state = useFavorites(api);
    await state.loadFavorites();
    const first = state.toggleFavorite(1);
    await state.toggleFavorite(1);
    expect(api.post).toHaveBeenCalledTimes(1);
    expect(state.busy.value).toBe(true);
    finish({ status: 201 });
    await first;
    expect(state.busy.value).toBe(false);
  });

  it('memblokir mutasi saat daftar gagal dimuat dan dapat dipulihkan dengan muat ulang', async () => {
    const api = client();
    api.get.mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce(list([]));
    const state = useFavorites(api);
    await state.loadFavorites();
    await state.toggleFavorite(1);
    expect(api.post).not.toHaveBeenCalled();
    expect(state.ready.value).toBe(false);
    expect(state.loadError.value).toContain('Gagal memuat favorit');
    await state.loadFavorites();
    expect(state.ready.value).toBe(true);
    expect(state.loadError.value).toBe('');
  });

  it('tidak menganggap daftar mutakhir ketika refresh sesudah mutasi gagal', async () => {
    const api = client();
    api.get.mockResolvedValueOnce(list([])).mockRejectedValueOnce(new Error('offline'));
    api.post.mockResolvedValue({ status: 201 });
    const state = useFavorites(api);
    await state.loadFavorites();
    await state.toggleFavorite(1);
    expect(state.ready.value).toBe(false);
    expect(state.loadError.value).toContain('Gagal memuat favorit');
    expect(state.busy.value).toBe(false);
    await state.toggleFavorite(2);
    expect(api.post).toHaveBeenCalledTimes(1);
  });
});
