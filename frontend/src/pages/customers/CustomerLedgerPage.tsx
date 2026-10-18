import { useMemo, useState } from 'react'
import { useParams, useNavigate } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import apiService from '@/services/api'
import { LedgerEntry } from '@/types'
import { ArrowLeft, Calendar, Search, FileDown, Printer } from 'lucide-react'
import toast from 'react-hot-toast'
import { formatCurrency } from '@/utils'
import { formatIndianDate } from '@/lib/dateUtils'


export default function CustomerLedgerPage() {
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const [fromDate, setFromDate] = useState('')
  const [toDate, setToDate] = useState('')
  const [q, setQ] = useState('')

  const { data: ledgerResp, isLoading } = useQuery({
    queryKey: ['customer-ledger-page', id, fromDate, toDate],
    queryFn: () => apiService.getCustomerLedger(id!, {
      ...(fromDate && { from_date: fromDate }),
      ...(toDate && { to_date: toDate }),
    }),
    enabled: !!id,
  })

  const ledgerData: any = ledgerResp?.data || {}
  const entries: LedgerEntry[] = (ledgerData.statement?.entries as any) || []
  const currentBalance = Number(ledgerData.statement?.current_balance ?? 0)

  const filtered = useMemo(() => {
    const needle = q.trim().toLowerCase()
    if (!needle) return entries
    return entries.filter(e =>
      (e.description || '').toLowerCase().includes(needle) ||
      (e.transaction_type || '').toLowerCase().includes(needle) ||
      (e.reference_type || '').toLowerCase().includes(needle)
    )
  }, [entries, q])

  const totals = useMemo(() => {
    return {
      debits: filtered.reduce((s, e) => s + Number(e.debit_amount || 0), 0),
      credits: filtered.reduce((s, e) => s + Number(e.credit_amount || 0), 0),
    }
  }, [filtered])

  const handleExport = async () => {
    try {
      const resp = await apiService.downloadCustomerStatementPDF(id!, fromDate || undefined, toDate || undefined)
      const blob = new Blob([resp.data as any], { type: 'application/pdf' })
      const url = window.URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = url
      link.download = `customer-statement-${id}.pdf`
      link.click()
      window.URL.revokeObjectURL(url)
      toast.success('Statement downloaded')
    } catch (e: any) {
      toast.error(e?.message || 'Failed to download PDF')
    }
  }

  const handlePrint = () => {
    const win = window.open('', '', 'height=700,width=900')
    if (!win) return
    const rows = filtered.map(e => `
      <tr>
        <td>${formatIndianDate(e.transaction_date)}</td>
        <td>${e.transaction_type}</td>
        <td>${e.reference_type || ''}</td>
        <td>${e.description || ''}</td>
        <td style="text-align:right">${Number(e.debit_amount || 0).toFixed(2)}</td>
        <td style="text-align:right">${Number(e.credit_amount || 0).toFixed(2)}</td>
        <td style="text-align:right">${Number(e.balance || 0).toFixed(2)}</td>
      </tr>
    `).join('')
    win.document.write(`
      <html><head><title>Ledger</title>
      <style>table{width:100%;border-collapse:collapse} th,td{border:1px solid #ddd;padding:6px;font-family:Arial;font-size:12px}</style>
      </head><body>
      <h3>Customer Ledger</h3>
      <p>Period: ${fromDate || 'All'} to ${toDate || 'All'}</p>
      <table>
        <thead><tr>
          <th>Date</th><th>Type</th><th>Ref Type</th><th>Description</th><th>Debit</th><th>Credit</th><th>Balance</th>
        </tr></thead>
        <tbody>${rows}</tbody>
      </table>
      </body></html>
    `)
    win.document.close()
    win.focus()
    win.print()
  }

  return (
    <div className="p-6 space-y-6">
      <div className="flex items-center justify-between">
        <div className="flex items-center gap-3">
          <button onClick={() => navigate(-1)} className="p-2 hover:bg-gray-100 rounded-lg">
            <ArrowLeft className="h-5 w-5" />
          </button>
          <div>
            <h1 className="text-2xl font-bold text-gray-900">Customer Ledger</h1>
            <p className="text-gray-600">View transactions, export and print statements</p>
          </div>
        </div>
        <div className="flex items-center gap-2">
          <button onClick={handleExport} className="btn-secondary btn-md flex items-center gap-2"><FileDown className="h-4 w-4" /> Export PDF</button>
          <button onClick={handlePrint} className="btn-secondary btn-md flex items-center gap-2"><Printer className="h-4 w-4" /> Print</button>
        </div>
      </div>

      <div className="bg-white rounded-lg border border-gray-200 shadow-sm">
        <div className="p-4 border-b border-gray-200 grid grid-cols-1 md:grid-cols-4 gap-3">
          <div className="flex items-center gap-2">
            <Calendar className="h-4 w-4 text-gray-500" />
            <input type="date" className="input input-bordered input-sm w-full" value={fromDate} onChange={e => setFromDate(e.target.value)} />
          </div>
          <div className="flex items-center gap-2">
            <Calendar className="h-4 w-4 text-gray-500" />
            <input type="date" className="input input-bordered input-sm w-full" value={toDate} onChange={e => setToDate(e.target.value)} />
          </div>
          <div className="col-span-2 flex items-center gap-2">
            <Search className="h-4 w-4 text-gray-500" />
            <input type="text" className="input input-bordered input-sm w-full" placeholder="Search description/type..." value={q} onChange={e => setQ(e.target.value)} />
          </div>
        </div>
        <div className="p-4">
          {isLoading ? (
            <div className="py-12 text-center text-gray-500">Loading transactions...</div>
          ) : filtered.length === 0 ? (
            <div className="py-12 text-center text-gray-500">No transactions found</div>
          ) : (
            <div className="overflow-x-auto">
              <table className="min-w-full divide-y divide-gray-200">
                <thead className="bg-gray-50">
                  <tr>
                    <th className="px-4 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Date</th>
                    <th className="px-4 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Type</th>
                    <th className="px-4 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Ref Type</th>
                    <th className="px-4 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Description</th>
                    <th className="px-4 py-2 text-right text-xs font-semibold text-gray-700 uppercase">Debit</th>
                    <th className="px-4 py-2 text-right text-xs font-semibold text-gray-700 uppercase">Credit</th>
                    <th className="px-4 py-2 text-right text-xs font-semibold text-gray-700 uppercase">Balance</th>
                  </tr>
                </thead>
                <tbody className="bg-white divide-y divide-gray-200">
                  {filtered.map((e, idx) => (
                    <tr key={e.id || idx} className="hover:bg-gray-50">
                      <td className="px-4 py-2 text-sm text-gray-900">{formatIndianDate(e.transaction_date)}</td>
                      <td className="px-4 py-2 text-sm text-gray-900 capitalize">{e.transaction_type}</td>
                      <td className="px-4 py-2 text-sm text-gray-900">{e.reference_type || '-'}</td>
                      <td className="px-4 py-2 text-sm text-gray-900">{e.description}</td>
                      <td className="px-4 py-2 text-sm text-right text-gray-900">{formatCurrency(Number(e.debit_amount || 0))}</td>
                      <td className="px-4 py-2 text-sm text-right text-gray-900">{formatCurrency(Number(e.credit_amount || 0))}</td>
                      <td className="px-4 py-2 text-sm text-right text-gray-900">{formatCurrency(Number(e.balance || 0))}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          <div className="mt-4 grid grid-cols-2 md:grid-cols-4 gap-4">
            <div className="p-3 bg-gray-50 rounded border">
              <div className="text-xs text-gray-500">Total Debits</div>
              <div className="text-lg font-semibold text-gray-900">{formatCurrency(totals.debits)}</div>
            </div>
            <div className="p-3 bg-gray-50 rounded border">
              <div className="text-xs text-gray-500">Total Credits</div>
              <div className="text-lg font-semibold text-gray-900">{formatCurrency(totals.credits)}</div>
            </div>
            <div className="p-3 bg-gray-50 rounded border">
              <div className="text-xs text-gray-500">Net Change</div>
              <div className="text-lg font-semibold text-gray-900">{formatCurrency(totals.debits - totals.credits)}</div>
            </div>
            <div className="p-3 bg-gray-50 rounded border">
              <div className="text-xs text-gray-500">Current Balance</div>
              <div className="text-lg font-semibold text-gray-900">{formatCurrency(currentBalance)}</div>
            </div>
          </div>
        </div>
      </div>
    </div>
  )
}
