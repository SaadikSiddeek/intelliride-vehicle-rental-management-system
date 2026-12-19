import { formatMoney } from "@/lib/display-values.mjs";

const comparisons = { eq: "is", ne: "is not", gt: "is above", gte: "is at least", lt: "is below", lte: "is at most", contains: "contains", in: "is one of" };

export default function ReportInsights({ report }) {
  if (!report.metric_definitions) return null;
  const metrics = Object.entries(report.metric_definitions);
  const metric = metrics[0]?.[0];
  const group = report.columns.filter(column => !(column in report.metric_definitions));
  const values = group.length === 1 && report.rows.length > 1 && report.rows.length <= 10 && metric
    ? report.rows.map(row => [row[group[0]], Number(row[metric])]) : [];
  const max = Math.max(...values.map(([, value]) => value), 0);
  return <>
    {!!report.filters.criteria?.length && <ul className="agent-note agent-report-criteria">{report.filters.criteria.map((filter, index) =>
      <li key={index}>{filter.label} {comparisons[filter.op]} {Array.isArray(filter.value) ? filter.value.join(", ") : filter.value}</li>)}</ul>}
    {report.filters.rank_limit && <p className="agent-note">Showing up to {report.filters.rank_limit} of {report.matched_groups} matching groups.</p>}
    {max > 0 && values.every(([, value]) => Number.isFinite(value) && value >= 0) &&
      <div className="agent-bars" role="group" aria-label={metric + " comparison on this page"}>
        {values.map(([label, value], index) => <div key={index}><span>{label ?? "Unassigned"}</span><meter min={0} max={max} value={value} aria-label={String(label ?? "Unassigned")} /><strong>
          {report.money_columns?.includes(metric) ? formatMoney(value) : value.toLocaleString()}
        </strong></div>)}
      </div>}
    <details className="agent-note"><summary>How these figures are calculated</summary>
      <dl>{metrics.map(([label, explanation]) => <div key={label}><dt>{label}</dt><dd>{explanation}</dd></div>)}</dl>
    </details>
  </>;
}
