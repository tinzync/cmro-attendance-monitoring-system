<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // If an image is uploaded via file input
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = 'uploads/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $fileName = uniqid() . '_' . basename($_FILES['photo']['name']);
        $targetPath = $uploadDir . $fileName;

        if (move_uploaded_file($_FILES['photo']['tmp_name'], $targetPath)) {
            echo "<p style='color:green;'>Photo uploaded successfully: <a href='$targetPath' target='_blank'>View Image</a></p>";
        } else {
            echo "<p style='color:red;'>Failed to upload photo.</p>";
        }
    }

    // If a captured image is sent as Base64
    if (isset($_POST['capturedPhoto'])) {
        $data = $_POST['capturedPhoto'];

        if (strpos($data, 'data:image/jpeg;base64,') === 0) {
            $data = str_replace('data:image/jpeg;base64,', '', $data);
            $data = base64_decode($data);
            $uploadDir = 'uploads/';
            if (!file_exists($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            $fileName = 'captured_' . uniqid() . '.jpg';
            $filePath = $uploadDir . $fileName;
            file_put_contents($filePath, $data);

            echo "<p style='color:green;'>Captured photo saved successfully: <a href='$filePath' target='_blank'>View Image</a></p>";
        } else {
            echo "<p style='color:red;'>Invalid image data.</p>";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Photo Capture</title>
<style>
body { font-family: Arial, sans-serif; background: #f9fafb; padding: 20px; }
.container { max-width: 600px; margin: auto; background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
.video-container, .photo-preview { text-align: center; margin-top: 20px; }
button { margin: 5px; padding: 10px 15px; border: none; border-radius: 6px; cursor: pointer; }
button.camera { background-color: #4f46e5; color: white; }
button.upload { background-color: #2563eb; color: white; }
button.capture { background-color: #10b981; color: white; }
button.cancel { background-color: #ef4444; color: white; }
img { max-width: 100%; border-radius: 8px; margin-top: 10px; }
</style>
</head>
<body>
<div class="container">
    <h2>📸 Capture or Upload Photo</h2>
    <p>Select an option below to submit your photo.</p>

    <div>
        <button class="camera" onclick="openCamera()">Use Camera</button>
        <button class="upload" onclick="document.getElementById('fileInput').click()">Upload Photo</button>
    </div>

    <div class="video-container" id="cameraSection" style="display:none;">
        <video id="video" width="100%" height="400" autoplay playsinline></video><br>
        <button class="capture" onclick="capturePhoto()">Capture</button>
        <button class="cancel" onclick="closeCamera()">Cancel</button>
    </div>

    <div class="photo-preview" id="previewSection" style="display:none;">
        <h3>Captured Photo:</h3>
        <img id="capturedImage" alt="Captured">
        <form method="POST">
            <input type="hidden" name="capturedPhoto" id="capturedPhotoInput">
            <button type="submit" class="capture">Confirm & Submit</button>
            <button type="button" class="cancel" onclick="retakePhoto()">Retake</button>
        </form>
    </div>

    <form method="POST" enctype="multipart/form-data">
        <input type="file" name="photo" id="fileInput" accept="image/*" style="display:none;" onchange="this.form.submit()">
    </form>
</div>

<script>
let videoStream = null;

async function openCamera() {
    const video = document.getElementById('video');
    document.getElementById('cameraSection').style.display = 'block';
    document.getElementById('previewSection').style.display = 'none';

    try {
        videoStream = await navigator.mediaDevices.getUserMedia({ video: true });
        video.srcObject = videoStream;
    } catch (err) {
        alert("Unable to access camera. Please allow camera permissions or upload a photo instead.");
        console.error(err);
    }
}

function closeCamera() {
    if (videoStream) {
        videoStream.getTracks().forEach(track => track.stop());
    }
    document.getElementById('cameraSection').style.display = 'none';
}

function capturePhoto() {
    const video = document.getElementById('video');
    const canvas = document.createElement('canvas');
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;

    const ctx = canvas.getContext('2d');
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
    const photoData = canvas.toDataURL('image/jpeg', 0.8);

    document.getElementById('capturedImage').src = photoData;
    document.getElementById('capturedPhotoInput').value = photoData;
    document.getElementById('previewSection').style.display = 'block';
    document.getElementById('cameraSection').style.display = 'none';
    closeCamera();
}

function retakePhoto() {
    document.getElementById('previewSection').style.display = 'none';
    openCamera();
}
</script>
</body>
</html>
