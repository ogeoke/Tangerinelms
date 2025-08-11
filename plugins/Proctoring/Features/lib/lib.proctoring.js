//Chunk Upload Strategy
class ChunkUploader {
  constructor(sessionToken, idTrack) {
    this.sessionToken = sessionToken;
    this.idTrack = idTrack;
    this.uploadQueue = [];
    this.retryQueue = [];
    this.maxRetries = 3;
    this.retryDelay = 2000;
    this.uploadedChunks = new Set();
  }
  enqueueChunk(blob, chunkIndex) {
    this.uploadQueue.push({ blob, chunkIndex });
    if (!this.processing) {
      this.processQueue();
    }
  }

  async processQueue() {
    this.processing = true;
    while (this.uploadQueue.length > 0) {
      const { blob, chunkIndex } = this.uploadQueue.shift();
      try {
        await this.uploadChunk(blob, chunkIndex);
        console.log(`Chunk #${chunkIndex} uploaded successfully`);
      } catch (error) {
        console.error(`Failed to upload chunk #${chunkIndex}`, error);
        // Optionally: add fallback or abort logic here
      }
    }
    this.processing = false;
  }

  async uploadChunk(blob, chunkIndex) {
    const formData = new FormData();
    formData.append('chunk', blob);
    formData.append('sessionToken', this.sessionToken);
    formData.append('idTrack', this.idTrack);
    formData.append('chunkIndex', chunkIndex);
    formData.append('timestamp', Date.now());
    formData.append('checksum', await this.calculateChecksum(blob));
    return this.uploadWithRetry(formData, chunkIndex);
  }

  // retry logic
  async uploadWithRetry(formData, chunkIndex, maxRetries = this.maxRetries) {
    for (let attempt = 1; attempt <= maxRetries; attempt++) {
      try {
        const result = await this.executeUpload(formData, chunkIndex);
        if (result.success) return result;
      } catch (error) {
        if (attempt === maxRetries) throw error;

        const delay = Math.min(1000 * Math.pow(2, attempt), 10000);
        await new Promise(resolve => setTimeout(resolve, delay));
      }
    }
  }

async executeUpload(formData, chunkIndex) {
  try {
    const response = await fetch('ajax.server.php?r=lms/proctoring/saveChunk', {
      method: 'POST',
      body: formData
    });

    const raw = await response.text();
      let result;
      try {
        result = JSON.parse(raw);
      } catch (e) {
        throw new Error("Invalid JSON response from server");
      }
    if (result.success) {
      this.uploadedChunks.add(chunkIndex);
    //   this.onChunkUploaded(chunkIndex, result);
      return result;
    } else {
      const error = new Error(result.message || 'Upload failed ');
      console.error(`Chunk ${chunkIndex} upload failed:`, error);
      throw error;
    }
  } catch (error) {
    console.error(`Chunk ${chunkIndex} upload failed:`, error);
    throw error;
  }
}
  async calculateChecksum(blob) {
    const arrayBuffer = await blob.arrayBuffer();
    const hashBuffer = await crypto.subtle.digest('SHA-256', arrayBuffer);
    const hashArray = Array.from(new Uint8Array(hashBuffer));
    return hashArray.map(b => b.toString(16).padStart(2, '0')).join('');
  }

  async waitForAllUploads() {
    while (this.processing || this.uploadQueue.length > 0) {
      await new Promise(resolve => setTimeout(resolve, 100));
    }
  }

async mergeChunks() {
  try {
    const payload = {
      sessionToken: this.sessionToken,
      idTrack: this.idTrack,
      totalChunks: this.uploadedChunks.size,
      finalizeSession: true
    };

    const response = await fetch('ajax.server.php?r=lms/proctoring/mergeRecordingChunks', {
      method: 'POST',
      body: JSON.stringify(payload),
      headers: {
        'Content-Type': 'application/json'
      }
    });

    const raw = await response.text();
    let result;
    try {
      result = JSON.parse(raw);
    } catch (e) {
      throw new Error("Invalid JSON response from mergeChunks()");
    }

    if (result.success) {
      this.onMergeCompleted(result);
      return result;
    } else {
      throw new Error(result.message || "Merge failed");
    }

  } catch (error) {
    throw error;
  }
}

  getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  }

  onChunkUploaded(chunkIndex, result) {
    // Update progress indicator
    const progress = (this.uploadedChunks.size / this.totalChunks) * 100;
    this.updateProgressBar(progress);
  }

  onMergeCompleted(result) {
    console.log('Recording merged successfully:', result.finalVideoPath);
    // Update UI to show completion
  }
}

//recording configuration
const recordingConfig = {
  mimeType: 'video/webm;codecs=vp9,opus',
  videoBitsPerSecond: 500000,  // 500kbps for 720p
  audioBitsPerSecond: 64000,   // 64kbps for clear audio
  timeslice: 60000             // 1-minute chunks
};

