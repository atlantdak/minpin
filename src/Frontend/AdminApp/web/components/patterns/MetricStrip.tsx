import * as React from 'react';

export interface Metric {
  id: string;
  label: React.ReactNode;
  value: React.ReactNode;
  hint?: React.ReactNode;
  tone?: 'default' | 'success' | 'warning' | 'error';
  /**
   * Значение — число (сумма, счётчик). Тогда оно набирается крупным кеглем и
   * моноширинными цифрами. По умолчанию слот считается ТЕКСТОВЫМ: шапка брони
   * кладёт сюда дату и название услуги, и на кегле для чисел они переносились
   * на две строки, раздувая плитку и ломая выравнивание полосы.
   */
  numeric?: boolean;
}

export interface MetricStripProps {
  metrics: Metric[];
  action?: React.ReactNode;
}

export function MetricStrip({ metrics, action }: MetricStripProps) {
  return (
    <div className="metric-strip" role="group">
      {metrics.map((m) => (
        <div
          key={m.id}
          className={['metric', m.tone && m.tone !== 'default' ? `metric--${m.tone}` : '']
            .filter(Boolean)
            .join(' ')}
        >
          <div className="metric__label">{m.label}</div>
          <div className={m.numeric ? 'metric__value metric__value--num' : 'metric__value'}>
            {m.value}
          </div>
          {m.hint && <div className="metric__hint">{m.hint}</div>}
        </div>
      ))}
      {action && <div className="metric-strip__action">{action}</div>}
    </div>
  );
}
