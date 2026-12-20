import { Tabs } from '@mantine/core';
import { IconCategory, IconListDetails, IconRuler } from '@tabler/icons-react';
import { useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { PageHeader } from '@/components/PageHeader';
import { CatalogItemsTab } from './CatalogItemsTab';
import { CategoriesTab } from './CategoriesTab';
import { UnitsTab } from './UnitsTab';

export function CatalogPage() {
  const { t } = useTranslation();
  const [params, setParams] = useSearchParams();
  const tab = params.get('tab') ?? 'items';

  return (
    <>
      <PageHeader title={t('catalog.title')} description={t('catalog.description')} />
      <Tabs value={tab} onChange={(v) => setParams({ tab: v ?? 'items' }, { replace: true })} keepMounted={false}>
        <Tabs.List mb="md">
          <Tabs.Tab value="items" leftSection={<IconListDetails size={16} />}>{t('catalog.items')}</Tabs.Tab>
          <Tabs.Tab value="categories" leftSection={<IconCategory size={16} />}>{t('catalog.categories')}</Tabs.Tab>
          <Tabs.Tab value="units" leftSection={<IconRuler size={16} />}>{t('catalog.units')}</Tabs.Tab>
        </Tabs.List>
        <Tabs.Panel value="items"><CatalogItemsTab /></Tabs.Panel>
        <Tabs.Panel value="categories"><CategoriesTab /></Tabs.Panel>
        <Tabs.Panel value="units"><UnitsTab /></Tabs.Panel>
      </Tabs>
    </>
  );
}
