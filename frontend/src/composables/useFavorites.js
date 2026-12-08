import { computed, ref } from 'vue';

export function useFavorites(apiClient) {
  const favorites = ref([]);
  const limit = ref(3);
  const ready = ref(false);
  const loading = ref(false);
  const busy = ref(false);
  const loadError = ref('');
  const actionError = ref('');
  const message = ref('');
  const favoriteIds = computed(() => new Set(favorites.value.map((product) => product.id)));
  const isFavorite = (id) => favoriteIds.value.has(id);

  const loadFavorites = async () => {
    loading.value = true;
    loadError.value = '';
    try {
      const { data } = await apiClient.get('/favorites');
      favorites.value = data.data;
      limit.value = data.meta.limit;
      ready.value = true;
    } catch {
      ready.value = false;
      loadError.value = 'Gagal memuat favorit. Coba muat ulang favorit.';
    } finally {
      loading.value = false;
    }
  };

  const toggleFavorite = async (id) => {
    if (!ready.value || busy.value || loading.value) return;
    busy.value = true;
    actionError.value = '';
    message.value = '';
    const removing = isFavorite(id);
    try {
      if (removing) {
        await apiClient.delete(`/products/${id}/favorite`);
      } else {
        await apiClient.post(`/products/${id}/favorite`);
      }
      message.value = removing ? 'Produk dihapus dari favorit.' : 'Produk ditambahkan ke favorit.';
    } catch (error) {
      actionError.value = error.response?.data?.message || 'Gagal memperbarui favorit. Silakan coba lagi.';
    } finally {
      // Read the server after success OR rejection, including stale state in another tab.
      await loadFavorites();
      busy.value = false;
    }
  };

  return { favorites, limit, ready, loading, busy, loadError, actionError, message, isFavorite, loadFavorites, toggleFavorite };
}
