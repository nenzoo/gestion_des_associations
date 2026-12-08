import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
} from 'react';
import {
  fetchCurrentUser,
  loginWithCredentials,
  logout as logoutApi,
} from '../services/authService';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [isLoading, setIsLoading] = useState(true);

  const refreshUser = useCallback(async () => {
    const result = await fetchCurrentUser();
    if (result.ok) {
      setUser(result.user);
    } else {
      setUser(null);
    }
    setIsLoading(false);
    return result;
  }, []);

  useEffect(() => {
    let active = true;
    fetchCurrentUser().then((result) => {
      if (!active) {
        return;
      }
      setUser(result.ok ? result.user : null);
      setIsLoading(false);
    });

    return () => {
      active = false;
    };
  }, []);

  const login = useCallback(async (credentials) => {
    const result = await loginWithCredentials(credentials);
    if (result.ok) {
      setUser(result.user);
    } else {
      setUser(null);
    }
    return result;
  }, []);

  const logout = useCallback(async () => {
    await logoutApi();
    setUser(null);
  }, []);

  const value = useMemo(
    () => ({
      user,
      isAuthenticated: Boolean(user),
      isLoading,
      login,
      logout,
      refreshUser,
    }),
    [user, isLoading, login, logout, refreshUser]
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) {
    throw new Error('useAuth doit être utilisé à l’intérieur d’un AuthProvider.');
  }
  return ctx;
}
