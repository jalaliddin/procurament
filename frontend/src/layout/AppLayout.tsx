import { AppShell, Avatar, Badge, Burger, Group, Menu, NavLink, Progress, ScrollArea, Text, UnstyledButton, Indicator, ActionIcon } from '@mantine/core';
import { useDisclosure } from '@mantine/hooks';
import { IconBell, IconChevronDown, IconInfoCircle, IconLogout, IconUser } from '@tabler/icons-react';
import { useQuery } from '@tanstack/react-query';
import { Link, Outlet, useLocation, useNavigate, useNavigation } from 'react-router';
import { useTranslation } from 'react-i18next';
import { useAuth } from '@/auth/AuthProvider';
import { api } from '@/api/client';
import { navigation, enabledRoutes, type NavItem } from './navigation';
import classes from './AppLayout.module.css';

const linkClassNames = { root: classes.link, label: classes.linkLabel, children: classes.children, chevron: classes.chevron };

function isActive(pathname: string, to: string) {
  return to === '/' ? pathname === '/' : pathname === to || pathname.startsWith(to + '/');
}

export function AppLayout() {
  const [opened, { toggle, close }] = useDisclosure();
  const { user, canAny, logout } = useAuth();
  const { t } = useTranslation();
  const location = useLocation();
  const navigate = useNavigate();
  const navigationState = useNavigation().state;

  const counts = useQuery({
    queryKey: ['nav-counts'],
    queryFn: async () => (await api.get<{ data: { notifications: number; inbox: number; procurement?: number } }>('/nav-counts')).data.data,
    refetchInterval: 60_000,
  });

  const visible = (item: NavItem) => enabledRoutes.has(item.to) && (!item.any || canAny(item.any));

  const renderItem = (item: NavItem) => {
    const Icon = item.icon;
    if (item.children) {
      const children = item.children.filter(visible);
      if (!children.length || (item.any && !canAny(item.any))) return null;
      return (
        <NavLink
          key={item.key}
          label={t(item.key)}
          leftSection={<Icon size={18} stroke={1.6} />}
          defaultOpened={children.some((c) => isActive(location.pathname, c.to))}
          childrenOffset={0}
          classNames={linkClassNames}
        >
          {children.map(renderItem)}
        </NavLink>
      );
    }
    if (!visible(item)) return null;
    const badge = item.badgeKey && counts.data ? (counts.data[item.badgeKey as 'inbox' | 'procurement' | 'notifications'] || null) : null;
    return (
      <NavLink
        key={item.key}
        component={Link}
        to={item.to}
        label={t(item.key)}
        leftSection={<Icon size={18} stroke={1.6} />}
        active={isActive(location.pathname, item.to) && !(item.to === '/stock' && location.pathname !== '/stock')}
        onClick={close}
        classNames={linkClassNames}
        rightSection={badge ? <Badge size="sm" circle className={classes.badge}>{badge}</Badge> : undefined}
      />
    );
  };

  const handleLogout = async () => {
    await logout();
    navigate('/login', { replace: true });
  };

  return (
    <AppShell
      layout="alt"
      header={{ height: 60 }}
      navbar={{ width: 264, breakpoint: 'md', collapsed: { mobile: !opened } }}
      padding={{ base: 'sm', sm: 'lg' }}
    >
      <AppShell.Header className={classes.header}>
        <Group h="100%" px="md" justify="space-between" wrap="nowrap">
          <Group gap="sm" wrap="nowrap" style={{ minWidth: 0 }}>
            <Burger opened={opened} onClick={toggle} hiddenFrom="md" size="sm" aria-label="Menyu" />
            <UnstyledButton component={Link} to="/" hiddenFrom="md" aria-label={t('app.name')}>
              <img src="/favicon.svg" width={28} height={28} alt="" style={{ display: 'block' }} />
            </UnstyledButton>
            {user?.organization && (
              <Badge variant="default" size="lg" visibleFrom="sm" fw={500} tt="none" maw={460}>
                {user.organization.name}
                {user.department ? ` · ${user.department.name}` : ''}
              </Badge>
            )}
          </Group>
          <Group gap="xs" wrap="nowrap">
            {enabledRoutes.has('/notifications') && (
              <Indicator label={counts.data?.notifications} disabled={!counts.data?.notifications} size={16} offset={4} maxValue={99}>
                <ActionIcon variant="subtle" size="lg" component={Link} to="/notifications" aria-label={t('nav.notifications')}>
                  <IconBell size={20} />
                </ActionIcon>
              </Indicator>
            )}
            <Menu position="bottom-end" width={240} withinPortal>
              <Menu.Target>
                <UnstyledButton aria-label={t('nav.profile')}>
                  <Group gap={8} wrap="nowrap">
                    <Avatar color="brand" radius="xl" size={32}>
                      {user?.name.slice(0, 1)}
                    </Avatar>
                    <div style={{ lineHeight: 1.1 }} className="hide-mobile">
                      <Text size="sm" fw={600} lineClamp={1} maw={180}>
                        {user?.name}
                      </Text>
                      <Text size="xs" c="dimmed" lineClamp={1} maw={180}>
                        {user?.roles?.map((r) => r.label).join(', ')}
                      </Text>
                    </div>
                    <IconChevronDown size={14} />
                  </Group>
                </UnstyledButton>
              </Menu.Target>
              <Menu.Dropdown>
                <Menu.Item leftSection={<IconUser size={16} />} component={Link} to="/profile">
                  {t('nav.profile')}
                </Menu.Item>
                <Menu.Item leftSection={<IconInfoCircle size={16} />} component={Link} to="/about">
                  {t('nav.about')}
                </Menu.Item>
                <Menu.Divider />
                <Menu.Item color="red" leftSection={<IconLogout size={16} />} onClick={handleLogout}>
                  {t('nav.logout')}
                </Menu.Item>
              </Menu.Dropdown>
            </Menu>
          </Group>
        </Group>
      </AppShell.Header>
      <AppShell.Navbar className={classes.navbar}>
        <AppShell.Section className={classes.brand}>
          <Group justify="space-between" wrap="nowrap" gap="xs">
            <UnstyledButton component={Link} to="/" onClick={close} className={classes.brandLink}>
              <img src="/favicon.svg" width={32} height={32} alt="" />
              <div style={{ minWidth: 0 }}>
                <div className={classes.brandName}>{t('app.name')}</div>
                <div className={classes.brandSub}>{t('app.fullName')}</div>
              </div>
            </UnstyledButton>
            <Burger opened={opened} onClick={close} hiddenFrom="md" size="sm" color="white" aria-label="Menyuni yopish" />
          </Group>
        </AppShell.Section>
        <AppShell.Section grow component={ScrollArea} className={classes.menu}>
          {navigation.map(renderItem)}
        </AppShell.Section>
      </AppShell.Navbar>
      <AppShell.Main className={classes.main}>
        {navigationState === 'loading' && (
          <Progress value={100} animated size={3} radius={0} pos="fixed" top={0} left={0} right={0} style={{ zIndex: 1000 }} aria-label={t('common.loading')} />
        )}
        <Outlet />
      </AppShell.Main>
    </AppShell>
  );
}
