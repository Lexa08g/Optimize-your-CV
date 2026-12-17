import { Navigate, Route, Routes } from 'react-router-dom'
import { DashboardLayout } from '../components/layout/DashboardLayout'
import { AnalysisDetailPage } from '../pages/user/AnalysisDetailPage'
import { AnalysisHubPage } from '../pages/user/AnalysisHubPage'
import { CvDetailPage } from '../pages/user/CvDetailPage'
import { CvListPage } from '../pages/user/CvListPage'
import { CvUploadPage } from '../pages/user/CvUploadPage'
import { DashboardPage } from '../pages/user/DashboardPage'
import { JobCreatePage } from '../pages/user/JobCreatePage'
import { JobDetailPage } from '../pages/user/JobDetailPage'
import { JobListPage } from '../pages/user/JobListPage'
import { OptimizedCvEditorPage } from '../pages/user/OptimizedCvEditorPage'

export function AppRouter() {
  return (
    <Routes>
      <Route element={<DashboardLayout />}>
        <Route path="/" element={<DashboardPage />} />
        <Route path="/dashboard" element={<Navigate to="/" replace />} />
        <Route path="/cvs" element={<CvListPage />} />
        <Route path="/cvs/upload" element={<CvUploadPage />} />
        <Route path="/cvs/:id" element={<CvDetailPage />} />
        <Route path="/jobs" element={<JobListPage />} />
        <Route path="/jobs/new" element={<JobCreatePage />} />
        <Route path="/jobs/:id" element={<JobDetailPage />} />
        <Route path="/analysis" element={<AnalysisHubPage />} />
        <Route path="/analysis/:id" element={<AnalysisDetailPage />} />
        <Route path="/optimized-cvs" element={<Navigate to="/cvs?tab=optimized" replace />} />
        <Route path="/optimized-cvs/:id" element={<OptimizedCvEditorPage />} />
      </Route>

      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}
