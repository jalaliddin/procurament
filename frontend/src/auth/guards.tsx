import type { ReactNode } from 'react';
import { Navigate, useLocation } from 'react-router';
import { Center, Loader } from '@mantine/core';
import { useAuth } from './AuthProvider';
import { ForbiddenState } from '@/components/states';

export function RequireAuth({ children }: { children: ReactNode }) {
  const { user, loading } = useAuth();
  const location = useLocation();
  if (loading) {
    return (
      <Center h="100vh">
        <Loader />
      </Center>
    );
  }
  if (!user) {
    return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />;
  }
  return <>{children}</>;
}

/** Sahifa darajasidagi ruxsat: permissions’dan kamida bittasi kerak. */
export function RequirePermission({ any, children }: { any: string[]; children: ReactNode }) {
  const { canAny } = useAuth();
  if (!canAny(any)) return <ForbiddenState />;
  return <>{children}</>;
}

/** Komponent darajasida: ruxsat bo‘lmasa hech narsa ko‘rsatilmaydi. */
export function Can({ permission, any, children }: { permission?: string; any?: string[]; children: ReactNode }) {
  const { can, canAny } = useAuth();
  const allowed = permission ? can(permission) : any ? canAny(any) : false;
  return allowed ? <>{children}</> : null;
}
