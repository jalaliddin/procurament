import { Accordion, Button, Table } from '@mantine/core';
import {
  IconBell,
  IconBuildingWarehouse,
  IconChartBar,
  IconCheck,
  IconChecklist,
  IconClipboardList,
  IconTruckDelivery,
} from '@tabler/icons-react';
import type { ComponentType } from 'react';
import { Link } from 'react-router';
import { useTranslation } from 'react-i18next';
import { useAuth } from '@/auth/AuthProvider';
import classes from './LandingPage.module.css';

type IconType = ComponentType<{ size?: number; stroke?: number }>;

const FEATURES: { key: string; icon: IconType }[] = [
  { key: 'plan', icon: IconClipboardList },
  { key: 'stock', icon: IconBuildingWarehouse },
  { key: 'requests', icon: IconChecklist },
  { key: 'ssc', icon: IconTruckDelivery },
  { key: 'notifications', icon: IconBell },
  { key: 'reports', icon: IconChartBar },
];

// So‘rov yo‘li: tizimdagi haqiqiy ketma-ketlik (workflow o‘tishlari), bosqichlar bo‘yicha guruhlangan.
const STEPS: { key: string; phase?: 'plan' | 'approve' | 'ssc' }[] = [
  { key: 'plan', phase: 'plan' },
  { key: 'planApprove' },
  { key: 'request', phase: 'approve' },
  { key: 'head' },
  { key: 'procurement' },
  { key: 'management' },
  { key: 'accept', phase: 'ssc' },
  { key: 'stages' },
  { key: 'complete' },
];

const STAGE_COUNT = 12;
const ROLES = ['staff', 'head', 'procurement', 'management', 'sscSpecialist', 'sscWarehouse', 'auditor', 'admin'];
const FAQ = ['access', 'password', 'returned', 'stock', 'deadline', 'telegram'];

export function LandingPage() {
  const { t } = useTranslation();
  const { user } = useAuth();
  const cta = user ? { to: '/', label: t('landing.openApp') } : { to: '/login', label: t('landing.signIn') };

  return (
    <div className={classes.page}>
      <header className={classes.header}>
        <div className={`${classes.container} ${classes.headerInner}`}>
          <Link to={user ? '/' : '/about'} className={classes.brand}>
            <img src="/favicon.svg" width={32} height={32} alt="" />
            <span>{t('app.fullName')}</span>
          </Link>
          <nav className={classes.headerNav} aria-label={t('nav.about')}>
            <a href="#imkoniyatlar">{t('landing.nav.features')}</a>
            <a href="#tartib">{t('landing.nav.process')}</a>
            <a href="#rollar">{t('landing.nav.roles')}</a>
            <a href="#savollar">{t('landing.nav.faq')}</a>
          </nav>
          <Button component={Link} to={cta.to} className={classes.headerCta}>
            {cta.label}
          </Button>
        </div>
      </header>

      <main>
        <section className={classes.hero}>
          <div className={`${classes.container} ${classes.heroGrid}`}>
            <div>
              <h1 className={classes.h1}>{t('landing.hero.title')}</h1>
              <p className={classes.lead}>{t('landing.hero.lead')}</p>
              <div className={classes.actions}>
                <Button component={Link} to={cta.to} size="md">
                  {cta.label}
                </Button>
                <a href="#tartib" className={classes.secondaryLink}>
                  {t('landing.hero.process')}
                </a>
              </div>
              {!user && <p className={classes.note}>{t('landing.hero.note')}</p>}
            </div>
            <SampleRequest />
          </div>
        </section>

        <section id="imkoniyatlar" className={`${classes.section} ${classes.sectionAlt}`}>
          <div className={classes.container}>
            <h2 className={classes.h2}>{t('landing.features.title')}</h2>
            <p className={classes.sectionLead}>{t('landing.features.lead')}</p>
            <ul className={classes.features}>
              {FEATURES.map(({ key, icon: Icon }) => (
                <li key={key} className={classes.feature}>
                  <span className={classes.featureIcon} aria-hidden>
                    <Icon size={22} stroke={1.6} />
                  </span>
                  <h3 className={classes.h3}>{t(`landing.features.${key}.title`)}</h3>
                  <p className={classes.text}>{t(`landing.features.${key}.text`)}</p>
                </li>
              ))}
            </ul>
          </div>
        </section>

        <section id="tartib" className={classes.section}>
          <div className={classes.container}>
            <h2 className={classes.h2}>{t('landing.process.title')}</h2>
            <p className={classes.sectionLead}>{t('landing.process.lead')}</p>
            <ol className={classes.route}>
              {STEPS.map(({ key, phase }, i) => (
                <li key={key} className={classes.step} data-phase-start={phase ? '' : undefined}>
                  {phase && <p className={classes.phase}>{t(`landing.process.phases.${phase}`)}</p>}
                  <span className={classes.marker} aria-hidden>
                    {i + 1}
                  </span>
                  <div className={classes.stepBody}>
                    <h3 className={classes.h3}>{t(`landing.process.steps.${key}.title`)}</h3>
                    <p className={classes.who}>{t(`landing.process.steps.${key}.who`)}</p>
                    <p className={classes.text}>{t(`landing.process.steps.${key}.text`)}</p>
                    {key === 'stages' && <StageTrack />}
                  </div>
                </li>
              ))}
            </ol>
          </div>
        </section>

        <section id="rollar" className={`${classes.section} ${classes.sectionAlt}`}>
          <div className={classes.container}>
            <h2 className={classes.h2}>{t('landing.roles.title')}</h2>
            <p className={classes.sectionLead}>{t('landing.roles.lead')}</p>
            <div className={classes.tableWrap}>
              <Table verticalSpacing="md" horizontalSpacing="lg" className={classes.roles}>
                <Table.Thead>
                  <Table.Tr>
                    <Table.Th>{t('landing.roles.role')}</Table.Th>
                    <Table.Th>{t('landing.roles.duty')}</Table.Th>
                  </Table.Tr>
                </Table.Thead>
                <Table.Tbody>
                  {ROLES.map((key) => (
                    <Table.Tr key={key}>
                      <Table.Td className={classes.roleName}>{t(`landing.roles.${key}.name`)}</Table.Td>
                      <Table.Td>{t(`landing.roles.${key}.text`)}</Table.Td>
                    </Table.Tr>
                  ))}
                </Table.Tbody>
              </Table>
            </div>
          </div>
        </section>

        <section id="savollar" className={classes.section}>
          <div className={classes.container}>
            <h2 className={classes.h2}>{t('landing.faq.title')}</h2>
            <Accordion variant="separated" radius="md" mt={32} className={classes.faq} classNames={{ label: classes.faqControl }}>
              {FAQ.map((key) => (
                <Accordion.Item key={key} value={key}>
                  <Accordion.Control>{t(`landing.faq.${key}.q`)}</Accordion.Control>
                  <Accordion.Panel>
                    <p className={classes.text}>{t(`landing.faq.${key}.a`)}</p>
                  </Accordion.Panel>
                </Accordion.Item>
              ))}
            </Accordion>
          </div>
        </section>
      </main>

      <footer className={classes.footer}>
        <div className={`${classes.container} ${classes.footerInner}`}>
          <div>
            <p className={classes.footerText}>{t('landing.footer.contact')}</p>
            <p className={classes.copyright}>
              © {new Date().getFullYear()} {t('app.fullName')}
            </p>
          </div>
          <Button component={Link} to={cta.to} variant="default">
            {cta.label}
          </Button>
        </div>
      </footer>
    </div>
  );
}

/** Hero illyustratsiyasi: bitta so‘rovning tasdiqlash yo‘li (ilovadagi tarix ko‘rinishiga o‘xshash). */
function SampleRequest() {
  const { t } = useTranslation();
  const stops = [
    { name: t('landing.sample.head'), state: t('landing.sample.approved'), status: 'done' },
    { name: t('landing.sample.procurement'), state: t('landing.sample.agreed'), status: 'done' },
    { name: t('landing.sample.management'), state: t('landing.sample.approved'), status: 'done' },
    { name: t('landing.sample.ssc'), state: t('landing.sample.sscProgress'), status: 'current' },
    { name: t('landing.sample.done'), state: '', status: 'todo' },
  ] as const;

  return (
    <figure className={classes.card} aria-label={t('landing.sample.label')}>
      <div className={classes.cardHead}>
        <div>
          <p className={classes.cardTitle}>{t('landing.sample.title')}</p>
          <p className={classes.cardItem}>{t('landing.sample.item')}</p>
        </div>
        <span className={classes.cardTag}>{t('landing.sample.tag')}</span>
      </div>
      <ol className={classes.trail}>
        {stops.map((stop, i) => (
          <li key={stop.name} className={classes.stop} data-status={stop.status} style={{ '--i': i } as React.CSSProperties}>
            <span className={classes.dot} aria-hidden>
              {stop.status === 'done' && <IconCheck size={14} stroke={3} />}
            </span>
            <span className={classes.stopName}>{stop.name}</span>
            <span className={classes.stopState}>{stop.state}</span>
            {stop.status === 'current' && (
              <span className={classes.bar} aria-hidden>
                <span className={classes.barFill} />
              </span>
            )}
          </li>
        ))}
      </ol>
      <p className={classes.cardDue}>{t('landing.sample.due')}</p>
    </figure>
  );
}

/** SSC’ning 12 bosqichi — xarid qadami ichida. */
function StageTrack() {
  const { t } = useTranslation();
  return (
    <div className={classes.stagesBox}>
      <p className={classes.stagesLabel}>{t('landing.process.stagesLabel')}</p>
      <ol className={classes.stages}>
        {Array.from({ length: STAGE_COUNT }, (_, i) => (
          <li key={i} className={classes.stage}>
            <span className={classes.stageNo}>{i + 1}</span>
            <span>{t(`landing.process.stageNames.s${i + 1}`)}</span>
          </li>
        ))}
      </ol>
    </div>
  );
}
